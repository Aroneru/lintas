<?php

use App\Support\SimilarNames;

it('finds the known name that a new one was probably meant to be', function (string $name, ?string $known) {
    $names = new SimilarNames(['Dr. Ani Contoh, S.T., M.T.', 'Budi Permana', 'Dosen Fiktif 07', 'Li Na'], people: true);

    expect($names->find($name))->toBe($known);
})->with([
    'without the titles' => ['Ani Contoh', 'Dr. Ani Contoh, S.T., M.T.'],
    'with other titles' => ['Prof. Dr. Ir. ANI CONTOH, M.Si', 'Dr. Ani Contoh, S.T., M.T.'],
    'with a typing mistake' => ['Budi Pernama', 'Budi Permana'],
    'one letter less' => ['Budi Permna', 'Budi Permana'],
    'someone else' => ['Budi Santoso', null],
    'another number' => ['Dosen Fiktif 08', null],
    'a short name with another letter' => ['Li No', null],
]);

it('only looks at spaces and signs in codes, where one letter makes a difference', function (string $name, ?string $known) {
    expect(new SimilarNames(['TPL A', 'MK101', 'H 1.01'])->find($name))->toBe($known);
})->with([
    ['TPL-A', 'TPL A'],
    ['tpla', 'TPL A'],
    ['MK 101', 'MK101'],
    ['TPL B', null],
    ['MK102', null],
    // An "H" is only a title in front of a name.
    ['H1.01', 'H 1.01'],
    ['1.01', null],
]);

it('looks in the names that were added later too', function () {
    $names = new SimilarNames(people: true);
    $names->add('Ani Contoh');

    expect($names->find('Ani Contoh, M.T.'))->toBe('Ani Contoh');
});
