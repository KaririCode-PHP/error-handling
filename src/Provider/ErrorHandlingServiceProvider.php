<?php

declare(strict_types=1);

namespace KaririCode\ErrorHandling\Provider;

use Closure;
use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;
use KaririCode\Contract\ErrorHandling\ErrorHandler as ErrorHandlerContract;
use KaririCode\ErrorHandling\Contract\Reporter;
use KaririCode\ErrorHandling\Core\Reporter\LoggerReporter;
use KaririCode\ErrorHandling\ErrorHandler;
use KaririCode\ErrorHandling\Incident;
use Psr\Log\LoggerInterface;

/**
 * Puts the net in an application's container, once, under
 * kariricode/contract's ErrorHandling\ErrorHandler, where
 * kariricode/runtime's RuntimeFactory looks for it, and under this
 * package's ErrorHandler, for the code that calls handle() or uninstall()
 * (ADR-007).
 *
 * - The incidents go to the container's PSR-3 logger, through
 *   LoggerReporter, when Psr\Log\LoggerInterface is bound; otherwise to
 *   the PHP error log.
 * - The respond and correlate closures, and the bytes that the net reserves
 *   for a memory exhaustion, are the provider's constructor values, given
 *   where the entry script builds the provider.
 * - register() only binds and boot() does nothing: installing changes the
 *   process, so kariricode/runtime's run() installs the net, or a console
 *   script does, never the boot. A test that boots the application keeps
 *   PHPUnit's handlers.
 *
 * ARFA 1.3 P4: the component's own entry into the container, through the
 * contract's port. Spec 4.6: final, immutable.
 *
 * Preconditions: the container passes itself to the factories, as
 * kariricode/dependency-injection does. An entry under
 * Psr\Log\LoggerInterface holds a PSR-3 logger; another type fails with
 * PHP's TypeError when the net is built.
 *
 * Thread-safety: immutable; register() runs once, while the application
 * boots.
 *
 * Side effects: register() writes two bindings; the net is built the
 * first time either is resolved, and the contract's name resolves to the
 * same one.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Contract\DI\BindableContainer;
 * use KaririCode\ErrorHandling\Provider\ErrorHandlingServiceProvider;
 *
 * $container = new class implements BindableContainer {   // kariricode/dependency-injection does this
 *     private array $entries = [];
 *
 *     public function get(string $id): mixed { return $this->entries[$id]($this); }
 *     public function has(string $id): bool { return isset($this->entries[$id]); }
 *     public function bind(
 *         string $abstract,
 *         callable|string|null $concrete,
 *         bool $singleton = false,
 *     ): void {
 *         $this->entries[$abstract] = $concrete;
 *     }
 *     public function instance(string $abstract, mixed $value): void {}
 * };
 *
 * $provider = new ErrorHandlingServiceProvider(correlate: static fn (): string => 'req-42');
 * $provider->register($container);
 *
 * ini_set('error_log', '/dev/null');
 * $net = $container->get(KaririCode\Contract\ErrorHandling\ErrorHandler::class);
 *
 * assert($net->report(new RuntimeException('Payment declined'))->correlationId === 'req-42');
 * ```
 *
 * References: ADR-006, ADR-007; kariricode/contract's DI\ServiceProvider
 * (providers live with the components) and ErrorHandling\ErrorHandler;
 * kariricode/runtime's RuntimeFactory; PSR-11.
 *
 * @see https://www.php-fig.org/psr/psr-11/
 *
 * @api
 */
final readonly class ErrorHandlingServiceProvider implements ServiceProvider
{
    /**
     * @param (Closure(Incident): void)|null $respond answers an Uncaught or a Fatal incident to the caller
     * @param (Closure(): mixed)|null $correlate the ID of the current request or trace
     * @param int $reservedBytes what ErrorHandler::reserveMemory() takes; 64 KiB is the least
     */
    public function __construct(
        private ?Closure $respond = null,
        private ?Closure $correlate = null,
        private int $reservedBytes = 65536,
    ) {}

    #[\Override]
    public function register(BindableContainer $container): void
    {
        $container->bind(
            abstract: ErrorHandler::class,
            concrete: $this->net(...),
            singleton: true,
        );
        $container->bind(
            ErrorHandlerContract::class,
            static fn(BindableContainer $container): mixed => $container->get(ErrorHandler::class),
        );
    }

    #[\Override]
    public function boot(): void
    {
        // Nothing: run() of kariricode/runtime, or a console script, installs the net.
    }

    private function net(BindableContainer $container): ErrorHandler
    {
        $errors = new ErrorHandler(reporter: self::reporter($container), respond: $this->respond, correlate: $this->correlate);
        $errors->reserveMemory($this->reservedBytes);

        return $errors;
    }

    private static function reporter(BindableContainer $container): ?Reporter
    {
        if (!$container->has(LoggerInterface::class)) {
            return null;
        }

        /** @var LoggerInterface $logger the entry under PSR-3's name, which LoggerReporter's constructor checks; BindableContainer::get() returns mixed, as PSR-11's does, and neither PHPStan nor Psalm can tie an entry's type to its id (E-077) */
        $logger = $container->get(LoggerInterface::class);

        return new LoggerReporter($logger);
    }
}
