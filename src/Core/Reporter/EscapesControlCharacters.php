<?php

declare(strict_types=1);

namespace KaririCode\ErrorHandling\Core\Reporter;

/**
 * Writes a text so that it stays on its line of a log record: the control
 * characters of Unicode, its line and paragraph separators and its
 * bidirectional controls become the escapes of their bytes (`\n`, `\000`,
 * `\302\205`). They are the characters that kariricode/logging and the
 * messages of kariricode/exception escape too.
 *
 * It is a trait so that PHP loads it with the reporters: after a memory
 * exhaustion there may be no room to load a class.
 *
 * Preconditions: none. In a text that is not UTF-8, each byte outside
 * printable ASCII becomes an escape.
 *
 * Thread-safety: stateless.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\ErrorHandling\Core\Reporter\EscapesControlCharacters;
 *
 * $record = new class {
 *     use EscapesControlCharacters;
 *
 *     public function line(string $message): string
 *     {
 *         return self::escaped($message);
 *     }
 * };
 *
 * assert($record->line("Não paga.\nuncaught Forged") === 'Não paga.\nuncaught Forged');
 * assert($record->line("next\u{85}line") === 'next\302\205line');
 * ```
 *
 * References: MITRE CWE-117; Unicode TR #9 (the bidirectional controls).
 *
 * @see https://cwe.mitre.org/data/definitions/117.html
 *
 * @internal shared by the reporters of this package
 */
trait EscapesControlCharacters
{
    private const string UNSAFE = '/[\x{0}-\x{1F}\x{7F}-\x{9F}\x{61C}\x{200E}\x{200F}\x{2028}-\x{202E}\x{2066}-\x{2069}]/u';

    /** Every byte but printable ASCII, as addcslashes() reads it. */
    private const string BYTES = "\0..\37\177..\377";

    private static function escaped(string $text): string
    {
        // The pattern reads UTF-8 only and gives null for any other text
        return preg_replace_callback(self::UNSAFE, static fn(array $match): string => addcslashes($match[0], self::BYTES), $text)
            ?? addcslashes($text, self::BYTES);
    }
}
