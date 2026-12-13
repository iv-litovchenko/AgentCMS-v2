<?php

namespace App\Service;

class VaultTocIndexPreamble
{
    public const DEFAULT_BRIEF_HEADING = 'Бриф, контекст, инструкция и договоренности с агентом';

    /**
     * @return list<string>
     */
    public static function introLines(string $manifestBody, string $briefHeading = ''): array
    {
        $lines = [];
        $heading = trim($briefHeading);
        if ($heading === '') {
            $heading = self::DEFAULT_BRIEF_HEADING;
        }

        $lines[] = '# ' . $heading;
        $lines[] = '';

        $body = trim($manifestBody);
        if ($body !== '') {
            $bodyLines = preg_split("/\r\n|\n|\r/", $body);
            if ($bodyLines === false) {
                $bodyLines = [];
            }
            $i = 0;
            for ($i = 0; $i < count($bodyLines); $i = $i + 1) {
                $lines[] = $bodyLines[$i];
            }
        } else {
            $lines[] = '_Не заполнено._';
        }

        $lines[] = '';

        return $lines;
    }

    public static function acmsIdTableCell(int $acmsId): string
    {
        if ($acmsId <= 0) {
            return '—';
        }

        return (string) $acmsId;
    }
}