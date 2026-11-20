<?php

namespace App\Mail\Concerns;

trait EscapesMarkdown
{
    /**
     * Turns punctuation into numeric entities, which are never Markdown syntax; the plain-text part decodes them back.
     * Print the result with {!! !!}: every HTML-significant character is already an entity.
     */
    protected static function escapeMarkdown(?string $text): string
    {
        return preg_replace_callback('/[!-\/:-@\[-`{-~\t\r\n]/', fn (array $match): string => '&#'.ord($match[0]).';', (string) $text);
    }
}
