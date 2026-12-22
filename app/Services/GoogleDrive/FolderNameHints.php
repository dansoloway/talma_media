<?php

declare(strict_types=1);

namespace App\Services\GoogleDrive;

final class FolderNameHints
{
    /**
     * Pattern => canonical program label (matching TagTaxonomySeeder).
     * Longer phrases first so specific names win over short aliases.
     *
     * @var array<string, string>
     */
    private const PROGRAM_ALIASES = [
        // Bnai Ayish is both a program and a place.
        'Bnai Ayish' => 'Bnai Ayish',
        'Bnei Ayish' => 'Bnai Ayish',
        'Community Activities' => 'Community Activities',
        'Summer Fellowship' => 'Summer Program',
        'Summer Program' => 'Summer Program',
        'Full Year FYF' => 'FY Program',
        'FY Program' => 'FY Program',
        'Full Year' => 'FY Program',
        'Ambassadors' => 'Ambassadors',
        'Alumni' => 'Alumni',
        'STEM' => 'STEM',
        'Summer' => 'Summer Program',
        'FYF' => 'FY Program',
        'SF' => 'Summer Program',
        'FY' => 'FY Program',
    ];

    /**
     * Pattern => canonical place label (matching TagTaxonomySeeder).
     * Longer phrases first.
     *
     * @var array<string, string>
     */
    private const PLACE_ALIASES = [
        'Jerusalem East' => 'Jerusalem',
        'Jerusalem West' => 'Jerusalem',
        'Mitzpe Ramon' => 'Mitzpe Ramon',
        "Be'er Sheva" => "Be'er Sheva",
        'Beer Sheva' => "Be'er Sheva",
        'Nof HaGalil' => 'Nof HaGalil',
        'Ben Shemen' => 'Ben Shemen',
        'Bnai Ayish' => 'Bnai Ayish',
        'Bnei Ayish' => 'Bnai Ayish',
        'Kiryat Ata' => 'Kiryat Ata',
        'Jerusalem' => 'Jerusalem',
        'Tel Aviv' => 'Tel Aviv',
        'New York' => 'NYC',
        'Ashkelon' => 'Ashkelon',
        'Nahariya' => 'Nahariya',
        'Merhavim' => 'Merhavim',
        'Shefayim' => 'Shefayim',
        'Rehovot' => 'Rehovot',
        'Ofakim' => 'Ofakim',
        'Sderot' => 'Sderot',
        'Kseife' => 'Kseife',
        'Angola' => 'Angola',
        'Afula' => 'Afula',
        'Eilat' => 'Eilat',
        'Haifa' => 'Haifa',
        'JLM' => 'Jerusalem',
        'TLV' => 'Tel Aviv',
        'NYC' => 'NYC',
    ];

    /**
     * Parse year / program / place hints from a Drive folder name.
     *
     * @return array{year: int|null, program: string|null, place: string|null}
     */
    public function parse(string $name): array
    {
        $year = $this->parseYear($name);

        $place = null;
        foreach (self::PLACE_ALIASES as $pattern => $canonical) {
            if (preg_match('/\b'.preg_quote($pattern, '/').'\b/i', $name) === 1) {
                $place = $canonical;
                break;
            }
        }

        $program = null;
        foreach (self::PROGRAM_ALIASES as $pattern => $canonical) {
            if (preg_match('/\b'.preg_quote($pattern, '/').'\b/i', $name) === 1) {
                $program = $canonical;
                break;
            }
        }

        return [
            'year' => $year,
            'program' => $program,
            'place' => $place,
        ];
    }

    private function parseYear(string $name): ?int
    {
        if (preg_match('/\b(20\d{2}|19\d{2})\b/', $name, $matches) === 1) {
            return (int) $matches[1];
        }

        // Academic-year shorthand like "25/26" -> 2025
        if (preg_match('/\b(\d{2})\/(\d{2})\b/', $name, $matches) === 1) {
            $first = (int) $matches[1];
            $second = (int) $matches[2];
            if ($second === ($first + 1) % 100) {
                return 2000 + $first;
            }
        }

        return null;
    }
}
