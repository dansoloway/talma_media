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
