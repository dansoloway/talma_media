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

it('prefers Summer Program over bare Summer', function () {
    $hints = (new FolderNameHints)->parse('2025 Summer Program Ashkelon');

    expect($hints['program'])->toBe('Summer Program')
        ->and($hints['place'])->toBe('Ashkelon');
});

it('returns nulls when no hints are present', function () {
    $hints = (new FolderNameHints)->parse('Misc dumps');

    expect($hints)->toMatchArray([
        'year' => null,
        'program' => null,
        'place' => null,
    ]);
});
