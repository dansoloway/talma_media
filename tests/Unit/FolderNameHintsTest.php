<?php

declare(strict_types=1);

use App\Services\GoogleDrive\FolderNameHints;

it('parses year, program and place from a folder name', function () {
    $hints = (new FolderNameHints)->parse('2026 Summer Program Jerusalem');

    expect($hints)->toMatchArray([
        'year' => 2026,
        'program' => 'Summer Program',
        'place' => 'Jerusalem',
    ]);
});

it('maps SF and FYF aliases and academic years', function () {
    $parser = new FolderNameHints;

    expect($parser->parse('2024 Summer SF'))->toMatchArray([
        'year' => 2024,
        'program' => 'Summer Program',
        'place' => null,
    ]);

    expect($parser->parse('2022-23 Full Year FYF'))->toMatchArray([
        'year' => 2022,
        'program' => 'FY Program',
        'place' => null,
    ]);

    expect($parser->parse('25/26 FY photos - Social'))->toMatchArray([
        'year' => 2025,
        'program' => 'FY Program',
        'place' => null,
    ]);
});

it('recognizes real TALMA cities and aliases', function () {
    $parser = new FolderNameHints;

    expect($parser->parse('2022 SF Nof HaGalil Jonah Simmonds'))->toMatchArray([
        'year' => 2022,
        'program' => 'Summer Program',
        'place' => 'Nof HaGalil',
    ]);

    expect($parser->parse('JLM Mayor visit 11/05/23'))->toMatchArray([
        'year' => null,
        'program' => null,
        'place' => 'Jerusalem',
    ]);

    expect($parser->parse('Bnai Ayish from Stacey')['place'])->toBe('Bnai Ayish');
    expect($parser->parse('2023 Israel Teachers of the Year in NYC')['place'])->toBe('NYC');
});

it('treats Bnai Ayish as both a program and a place', function (string $name) {
    expect((new FolderNameHints)->parse($name))->toMatchArray([
        'program' => 'Bnai Ayish',
        'place' => 'Bnai Ayish',
    ]);
})->with(['2021 Bnai Ayish', '2022 Bnei Ayish']);

it('returns nulls when no hints are present', function () {
    $hints = (new FolderNameHints)->parse('Misc dumps');

    expect($hints)->toMatchArray([
        'year' => null,
        'program' => null,
        'place' => null,
    ]);
});

it('reads program, category, year and event from the folder position', function (array $names, array $expected) {
    expect((new FolderNameHints)->parsePosition($names))->toBe(array_combine(['year', 'program', 'category', 'event'], $expected));
})->with([
    'full year' => [['v2', 'Full Year', '2026-27', 'PD Tuesday - Ben Shemen'], [2026, 'FY Program', null, 'PD Tuesday - Ben Shemen']],
    'without the v2 folder' => [['Summer', '2026', 'קבלת שבת'], [2026, 'Summer Program', null, 'קבלת שבת']],
    'program' => [['v2', 'Programs', 'Bnei Ayish', '2021-22'], [2021, 'Bnai Ayish', null, null]],
    'program not known yet' => [['v2', 'Programs', 'New Thing', '2026-27', 'Launch'], [2026, 'New Thing', null, 'Launch']],
    'below the event' => [['v2', 'Events', '2026', 'Teacher of the State NYC', 'Summer 2024 talk'], [2026, null, 'Events', 'Teacher of the State NYC']],
    'staff' => [['v2', 'Staff', '2024'], [2024, null, 'Staff', null]],
    'top folder' => [['v2', 'Programs'], [null, null, null, null]],
]);

it('ignores folders outside the agreed structure', function () {
    expect((new FolderNameHints)->parsePosition(['2024 Summer SF', 'Ashkelon']))->toBeNull()
        ->and((new FolderNameHints)->parsePosition(['v2']))->toBeNull();
});

it('recognizes Hebrew place names', function (string $name, ?string $place) {
    expect((new FolderNameHints)->parse($name)['place'])->toBe($place);
})->with([
    ['קבלת שבת - בן שמן', 'Ben Shemen'],
    ['חנוכה בבן שמן', 'Ben Shemen'],
    ['טיול לאילת', 'Eilat'],
    ['ביקור בירושלים 2026', 'Jerusalem'],
    ['יום שלישי', null],
    ['Be’er Sheva visit', "Be'er Sheva"],
]);
