<?php

declare(strict_types=1);

namespace App\Services\GoogleDrive;

final class FolderNameHints
{
    /**
     * Longer phrases first so "Summer Program" wins over a bare "Summer" alias.
     *
     * @var list<string>
     */
    private const KNOWN_PROGRAMS = [
        'Community Activities',
        'Summer Program',
        'FY Program',
        'Ambassadors',
        'Alumni',
        'STEM',
        'Summer',
        'FY',
    ];

    /**
     * @var list<string>
     */
    private const KNOWN_PLACES = [
        'Jerusalem',
        'Ashkelon',
        'Nahariya',
        'Sderot',
        'Eilat',
    ];

    /**
     * Parse year / program / place hints from a Drive folder name.
     *
     * @return array{year: int|null, program: string|null, place: string|null}
     */
    public function parse(string $name): array
    {
        $year = null;
        if (preg_match('/\b(20\d{2}|19\d{2})\b/', $name, $matches) === 1) {
            $year = (int) $matches[1];
        }

        $place = null;
        foreach (self::KNOWN_PLACES as $candidate) {
            if (preg_match('/\b'.preg_quote($candidate, '/').'\b/i', $name) === 1) {
                $place = $candidate;
                break;
            }
        }

        $program = null;
        foreach (self::KNOWN_PROGRAMS as $candidate) {
            if (preg_match('/\b'.preg_quote($candidate, '/').'\b/i', $name) === 1) {
                $program = $candidate;
                break;
            }
        }

        return [
            'year' => $year,
            'program' => $program,
            'place' => $place,
        ];
    }
}
