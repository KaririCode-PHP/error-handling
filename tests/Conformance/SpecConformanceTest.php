<?php

declare(strict_types=1);

namespace KaririCode\ErrorHandling\Tests\Conformance;

use KaririCode\ErrorHandling\Core\Process\PhpProcess;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * KaririCode Specification 4.6.0 conformance of src/ (§29.2): every rule
 * runs over every type. The accepted deviations are listed here, each with
 * its decision record, and the rules fail when the list and the code drift
 * apart.
 */
#[CoversNothing]
final class SpecConformanceTest extends TestCase
{
    private const string SOURCE = __DIR__ . '/../../src';

    private const string ROOT = __DIR__ . '/../..';

    /** PHP's process-wide error functions: only the Process adapter calls them (ADR-003). */
    private const array PROCESS_FUNCTIONS = [
        'set_error_handler',
        'restore_error_handler',
        'set_exception_handler',
        'restore_exception_handler',
        'register_shutdown_function',
        'error_reporting',
        'error_get_last',
        'error_clear_last',
        'error_log',
        'ini_set',
        'http_response_code',
        'headers_sent',
        'header',
        'header_remove',
        'ob_get_level',
        'ob_end_clean',
        'ob_clean',
    ];

    #[Test]
    public function eachFileDeclaresStrictTypesItsNamespaceAndOneTypeNamedAfterIt(): void
    {
        $found = [];

        foreach (self::files() as $relative => $file) {
            $source = (string) file_get_contents($file);
            $namespace = 'KaririCode\ErrorHandling' . (dirname($relative) === '.' ? '' : '\\' . str_replace('/', '\\', dirname($relative)));
            $declared = preg_match_all('/^(?:final |abstract |readonly )*(?:class|interface|trait|enum) (\w+)/m', $source, $names);

            if (!str_contains($source, "declare(strict_types=1);\n\nnamespace {$namespace};")) {
                $found[] = $relative . ': strict types and namespace ' . $namespace;
            }

            if ($declared !== 1 || $names[1][0] !== basename($file, '.php')) {
                $found[] = $relative . ': one type named after the file';
            }
        }

        self::assertSame([], $found);
        self::assertCount(11, self::types(), 'src/ holds the 11 types of SPEC-001 §2');
    }

    #[Test]
    public function everyTypeCarriesOneTierOfTheCompatibilityPromise(): void
    {
        $found = [];

        foreach (self::types() as $type) {
            $tiers = preg_match_all('/^\s*\*\s*@(api|experimental|internal)\b/m', (string) $type->getDocComment());

            if ($tiers !== 1) {
                $found[] = $type->getName() . ': ' . $tiers . ' tiers (§32.3)';
            }
        }

        self::assertSame([], $found);
    }

    #[Test]
    public function everyClassIsFinal(): void
    {
        foreach (self::types() as $type) {
            if (!$type->isInterface() && !$type->isTrait() && !$type->isEnum()) {
                self::assertTrue($type->isFinal(), $type->getName() . ' is final');
            }
        }
    }

    #[Test]
    public function namesFollowSection16AndAvoidVagueNouns(): void
    {
        $found = [];

        foreach (self::types() as $type) {
            if (preg_match('/Interface$|(?:Manager|Helper|Utils?)(?=[A-Z]|$)/', $type->getShortName()) === 1) {
                $found[] = $type->getShortName() . ': forbidden suffix (§16.3, §18)';
            }
        }

        self::assertSame([], $found);
    }

    #[Test]
    public function noZeroArgumentGettersSettersSerializersOrMagicMethods(): void
    {
        $found = [];

        foreach (self::ownMethods() as $name => $method) {
            $short = $method->getName();

            if (preg_match('/^get(?:[A-Z_]|$)/', $short) === 1 && $method->getNumberOfParameters() === 0) {
                $found[] = $name . ': zero-argument getter (§18)';
            }

            if (preg_match('/^set[A-Z]/', $short) === 1) {
                $found[] = $name . ': setter (§18)';
            }

            if (in_array(strtolower($short), ['toarray', 'fromarray', 'jsonserialize'], true)) {
                $found[] = $name . ': serializes itself (§18)';
            }

            if (str_starts_with($short, '__') && $short !== '__construct') {
                $found[] = $name . ': magic method (§29.2)';
            }
        }

        self::assertSame([], $found);
    }

    #[Test]
    public function stateIsWriteProtectedAndNeverStatic(): void
    {
        $found = [];

        foreach (self::types() as $type) {
            foreach ($type->getProperties() as $property) {
                if ($property->getDeclaringClass()->getName() !== $type->getName()) {
                    continue;
                }

                if ($property->isStatic()) {
                    $found[] = $type->getName() . '::$' . $property->getName() . ': static state (§18, §29.2)';
                }

                if ($property->isPublic() && !$property->isReadOnly()) {
                    $found[] = $type->getName() . '::$' . $property->getName() . ': public and writable';
                }
            }
        }

        self::assertSame([], $found);
    }

    #[Test]
    public function constantsAreTyped(): void
    {
        $found = [];

        foreach (self::types() as $type) {
            foreach ($type->getReflectionConstants() as $constant) {
                if ($constant->getDeclaringClass()->getName() === $type->getName() && !$constant->isEnumCase() && !$constant->hasType()) {
                    $found[] = $type->getName() . '::' . $constant->getName();
                }
            }
        }

        self::assertSame([], $found);
    }

    #[Test]
    public function noClassExtendsAnother(): void
    {
        foreach (self::types() as $type) {
            self::assertFalse($type->getParentClass(), $type->getName() . ': composition, not inheritance (§18)');
        }
    }

    #[Test]
    public function thePackageDeclaresNoExceptionAndThrowsOnlyPhpsErrorException(): void
    {
        $thrown = [];

        foreach (self::types() as $type) {
            self::assertFalse($type->isSubclassOf(\Throwable::class), $type->getName() . ' is not an exception (ADR-001)');
        }

        foreach (self::files() as $relative => $file) {
            // Without comments: the examples of the docblocks create PHP's own exceptions
            preg_match_all('/\bnew\s+\\\\?(\w+(?:Exception|Error))\s*\(/', php_strip_whitespace($file), $creations);

            foreach ($creations[1] as $class) {
                $thrown[] = $relative . ': ' . $class;
            }
        }

        self::assertSame(['ErrorHandler.php: ErrorException', 'ErrorHandler.php: ErrorException', 'ErrorHandler.php: ErrorException', 'Incident.php: ErrorException'], $thrown);
    }

    #[Test]
    public function onlyTheProcessAdapterCallsPhpsProcessWideErrorFunctionsOrEndsTheProcess(): void
    {
        $found = [];

        foreach (self::files() as $relative => $file) {
            if ($relative === 'Core/Process/PhpProcess.php') {
                continue;
            }

            foreach (\PhpToken::tokenize((string) file_get_contents($file)) as $token) {
                if ($token->is(T_EXIT) || ($token->is(T_STRING) && in_array(strtolower($token->text), self::PROCESS_FUNCTIONS, true))) {
                    $found[] = $relative . ': ' . $token->text;
                }
            }
        }

        self::assertSame([], $found);
        self::assertTrue((new ReflectionClass(PhpProcess::class))->isFinal());
    }

    #[Test]
    public function sourceAvoidsSuppressionAndDebugConstructs(): void
    {
        $found = [];

        foreach (self::files() as $relative => $file) {
            foreach (\PhpToken::tokenize((string) file_get_contents($file)) as $token) {
                if ($token->text === '@' || $token->is([T_EVAL, T_PRINT])) {
                    $found[] = $relative . ': ' . $token->text;
                }

                if ($token->is(T_STRING) && in_array(strtolower($token->text), ['var_dump', 'print_r', 'var_export', 'debug_zval_dump'], true)) {
                    $found[] = $relative . ': ' . $token->text;
                }
            }
        }

        self::assertSame([], $found);
    }

    #[Test]
    public function docblocksMeetTheFiveCriteria(): void
    {
        $markers = [
            'preconditions (C2)' => 'Preconditions',
            'thread-safety (C2)' => 'Thread-safety:',
            'side effects (C3)' => 'Side effects:',
            'example (C4)' => 'Example',
            'references (C5)' => 'References:',
            'link (C5)' => '@see https://',
        ];
        $missing = [];

        foreach (self::types() as $type) {
            $docblock = (string) $type->getDocComment();

            foreach ($markers as $criterion => $marker) {
                if (!str_contains($docblock, $marker)) {
                    $missing[] = $type->getShortName() . ': ' . $criterion;
                }
            }

            if (preg_match('/@(?:package|author|license|copyright|version)\b/', $docblock) === 1) {
                $missing[] = $type->getShortName() . ': authorship tag';
            }

            if (preg_match('/\A\/\*\*\s+\*\s+Represents\b/', $docblock) === 1) {
                $missing[] = $type->getShortName() . ': C1 states the domain role, not "Represents"';
            }
        }

        self::assertSame([], $missing);
    }

    #[Test]
    public function adrAndSpecReferencesResolve(): void
    {
        $missing = [];
        $adrs = array_map(static fn(string $file): string => substr(basename($file), 0, 7), glob(self::ROOT . '/docs/adr/ADR-*.md') ?: []);

        foreach (self::files() as $relative => $file) {
            $source = (string) file_get_contents($file);
            // Specification ADR-001 is the ecosystem's, not this package's
            preg_match_all('/(?<!Specification )\b(ADR-\d{3})\b/', $source, $references);

            foreach (array_unique($references[1]) as $adr) {
                if (!in_array($adr, $adrs, true)) {
                    $missing[] = $relative . ': ' . $adr;
                }
            }

            if (str_contains($source, 'SPEC-001') && !is_file(self::ROOT . '/docs/spec/SPEC-001-error-handling.md')) {
                $missing[] = $relative . ': SPEC-001';
            }
        }

        self::assertSame([], $missing, 'all ADR/SPEC references intact (§29.2)');
    }

    #[Test]
    public function adrsFollowTheCanonicalSections(): void
    {
        $adrs = glob(self::ROOT . '/docs/adr/ADR-[0-9][0-9][0-9]-*.md') ?: [];
        self::assertCount(9, $adrs);

        foreach ($adrs as $adr) {
            preg_match_all('/^## (.+)$/m', (string) file_get_contents($adr), $sections);
            $order = array_values(array_intersect($sections[1], ['Context', 'Decision', 'Consequences', 'Alternatives Considered', 'References']));

            self::assertSame(['Context', 'Decision', 'Consequences', 'Alternatives Considered', 'References'], $order, basename($adr));
        }
    }

    #[Test]
    public function theRuntimeDependsOnPhpTheContractTheExceptionPackageAndPsr3(): void
    {
        /** @var array{require: array<string, string>, extra: array{kariricode: array{arfa: array{version: string, level: int}, asvs: array{version: string, level: int}, spec: string}}} $composer */
        $composer = json_decode((string) file_get_contents(self::ROOT . '/composer.json'), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame(
            ['php' => '^8.4', 'kariricode/contract' => '^2.15', 'kariricode/exception' => '^3.0', 'psr/log' => '^3.0'],
            $composer['require'],
            'Spec §31: the error-handling port of kariricode/contract 2.15 (ADR-006), the classification of kariricode/exception 2.1 (Failure, Category) and the PSR-3 interface; no protocol package (ADR-001)',
        );
        self::assertArrayNotHasKey('require-dev', $composer, 'the toolchain comes from devkit.php (ADR-004)');
        self::assertSame(['version' => '1.3', 'level' => 1], $composer['extra']['kariricode']['arfa'], '§29.3 G4');
        self::assertSame(['version' => '5.0', 'level' => 1], $composer['extra']['kariricode']['asvs'], '§29.3 G4');
        self::assertSame('4.11.0', $composer['extra']['kariricode']['spec'], 'E-044');
    }

    #[Test]
    public function importsStayWithinThePackageTheContractsPortTheExceptionPackageAndPsr3(): void
    {
        $found = [];

        foreach (self::files() as $relative => $file) {
            preg_match_all('/^use ((?:KaririCode|Psr)\\\\[A-Za-z]+)\\\\([A-Za-z]+)/m', (string) file_get_contents($file), $imports, PREG_SET_ORDER);

            foreach ($imports as [, $namespace, $next]) {
                $provider = $relative === 'Provider/ErrorHandlingServiceProvider.php';
                $psr3 = $namespace === 'Psr\Log' && ($relative === 'Core/Reporter/LoggerReporter.php' || $provider);
                $port = $namespace === 'KaririCode\Contract' && $next === 'ErrorHandling' && ($provider || in_array($relative, ['ErrorHandler.php', 'Incident.php'], true));
                $di = $namespace === 'KaririCode\Contract' && $next === 'DI' && $provider;

                if (!$psr3 && !$port && !$di && !in_array($namespace, ['KaririCode\ErrorHandling', 'KaririCode\Exception'], true)) {
                    $found[] = $relative . ': ' . $namespace . '\\' . $next;
                }
            }
        }

        self::assertSame([], $found, 'the net knows no protocol (Specification ADR-001, decision 6); only LoggerReporter and the provider speak PSR-3, only ErrorHandler, Incident and the provider name the contract\'s port (ADR-006), and only the provider its DI contracts (ADR-007)');
    }

    /**
     * @return array<string, string> path relative to src/ => absolute path
     */
    private static function files(): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::SOURCE, \FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if ($file instanceof \SplFileInfo && $file->getExtension() === 'php') {
                $files[str_replace('\\', '/', substr($file->getPathname(), strlen(self::SOURCE) + 1))] = $file->getPathname();
            }
        }

        ksort($files);

        return $files;
    }

    /**
     * @return list<ReflectionClass<object>>
     */
    private static function types(): array
    {
        $types = [];

        foreach (array_keys(self::files()) as $relative) {
            $name = 'KaririCode\ErrorHandling\\' . str_replace('/', '\\', substr($relative, 0, -4));

            if (class_exists($name) || interface_exists($name) || enum_exists($name) || trait_exists($name)) {
                $types[] = new ReflectionClass($name);
            }
        }

        return $types;
    }

    /**
     * @return array<string, ReflectionMethod> Type::method => method declared by that type
     */
    private static function ownMethods(): array
    {
        $methods = [];

        foreach (self::types() as $type) {
            foreach ($type->getMethods() as $method) {
                if ($method->getDeclaringClass()->getName() === $type->getName()) {
                    $methods[$type->getName() . '::' . $method->getName()] = $method;
                }
            }
        }

        return $methods;
    }
}
