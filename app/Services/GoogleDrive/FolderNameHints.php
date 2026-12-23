<?php

declare(strict_types=1);

namespace App\Services\GoogleDrive;

final class FolderNameHints
{
    /** Top folder => program label. "Programs" names its program one level down. */
    private const PROGRAM_FOLDERS = [
        'full year' => 'FY Program',
        'summer' => 'Summer Program',
        'alumni' => 'Alumni Program',
        'programs' => null,
    ];

    /** Top folder => category label. */
    private const CATEGORY_FOLDERS = [
        'staff' => 'Staff',
        'events' => 'Events',
        'conference' => 'Conference',
        'marketing' => 'Marketing',
    ];

    /** Folder that may sit between the Drive root and the top folders. */
    private const WRAPPER_FOLDER = 'v2';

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
        'Adult Education' => 'Adult Education',
        'TALMA Plus' => 'TALMA Plus',
        'We Speak' => 'We Speak',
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
     * Hebrew place name => canonical place label. Longer phrases first.
     *
     * @var array<string, string>
     */
    private const HEBREW_PLACE_ALIASES = [
        'מצפה רמון' => 'Mitzpe Ramon',
        'קריית אתא' => 'Kiryat Ata',
        'קרית אתא' => 'Kiryat Ata',
        'נוף הגליל' => 'Nof HaGalil',
        'בני עי״ש' => 'Bnai Ayish',
        'בני עי"ש' => 'Bnai Ayish',
        'בני עיש' => 'Bnai Ayish',
        'באר שבע' => "Be'er Sheva",
        'תל אביב' => 'Tel Aviv',
        'ניו יורק' => 'NYC',
        'בן שמן' => 'Ben Shemen',
        'ירושלים' => 'Jerusalem',
        'אשקלון' => 'Ashkelon',
        'רחובות' => 'Rehovot',
        'מרחבים' => 'Merhavim',
        'אופקים' => 'Ofakim',
        'כסייפה' => 'Kseife',
        'נהריה' => 'Nahariya',
        'שדרות' => 'Sderot',
        'שפיים' => 'Shefayim',
        'אנגולה' => 'Angola',
        'עפולה' => 'Afula',
        'אילת' => 'Eilat',
        'חיפה' => 'Haifa',
    ];

    /**
     * Read a folder's metadata from its position in the agreed Drive structure:
     * {top folder}/{year}/{event}, or Programs/{program}/{year}/{event}.
     *
     * @param  list<string>  $names  Folder names from just below the Drive root down to the folder itself
     * @return array{year: int|null, program: string|null, category: string|null, event: string|null}|null
     *                                                                                                     Null when the folder is outside that structure
     */
    public function parsePosition(array $names): ?array
    {
        $names = array_map(trim(...), $names);

        if (mb_strtolower($names[0] ?? '') === self::WRAPPER_FOLDER) {
            array_shift($names);
        }

        $top = mb_strtolower((string) array_shift($names));
        $category = self::CATEGORY_FOLDERS[$top] ?? null;

        if ($category === null && ! array_key_exists($top, self::PROGRAM_FOLDERS)) {
            return null;
        }

        $program = self::PROGRAM_FOLDERS[$top] ?? null;

        if ($top === 'programs' && $names !== []) {
            $name = array_shift($names);
            $program = $this->parse($name)['program'] ?? $name;
        }

        $year = null;
        $event = null;

        // Single year (2026) or school year (2026-27).
        if (preg_match('/^((?:19|20)\d{2})(?:-(?:\d{2}|\d{4}))?$/', $names[0] ?? '', $matches) === 1) {
            $year = (int) $matches[1];
            $event = $names[1] ?? null;
        }

        return [
            'year' => $year,
            'program' => $program,
            'category' => $category,
            'event' => $event,
        ];
    }

    /**
     * Parse year / program / place hints from a Drive folder name.
     *
     * @return array{year: int|null, program: string|null, place: string|null}
     */
    public function parse(string $name): array
    {
        $year = $this->parseYear($name);

        $place = $this->parsePlace($name);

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

    private function parsePlace(string $name): ?string
    {
        $name = str_replace('’', "'", $name);

        foreach (self::PLACE_ALIASES as $pattern => $canonical) {
            if (preg_match('/\b'.preg_quote($pattern, '/').'\b/i', $name) === 1) {
                return $canonical;
            }
        }

        foreach (self::HEBREW_PLACE_ALIASES as $pattern => $canonical) {
            // Allow a one-letter prefix: "in", "to", "from", "of", "and".
            if (preg_match('/(?<!\pL)[בלמשו]?'.preg_quote($pattern, '/').'(?!\pL)/u', $name) === 1) {
                return $canonical;
            }
        }

        return null;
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
