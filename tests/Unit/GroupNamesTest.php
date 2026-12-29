<?php

use App\Academic\GroupNames;
use App\Academic\Models\StudentGroup;

beforeEach(function () {
    $this->group = fn (string $name, ?int $semester = 3): StudentGroup => new StudentGroup(['name' => $name, 'semester' => $semester]);
    $this->names = new GroupNames(array_map($this->group, ['TPL', 'TPL A', 'TPL A P1', 'TPL AB', 'MNJ B']));
});

it('knows to which group a practical group belongs', function (string $name, ?string $parent) {
    expect($this->names->parent(($this->group)($name))?->name)->toBe($parent);
})->with([
    ['TPL A P1', 'TPL A'],
    ['tpl a p3', 'TPL A'],
    ['TPL A P1 x', 'TPL A P1'],
    ['TPL A', 'TPL'],
    ['TPL', null],
    // Only whole words count.
    ['TPL ABC', 'TPL'],
    ['MNJ B1', null],
    ['EKW A', null],
]);

it('keeps the years apart', function () {
    $this->names->add($first = ($this->group)('TPL A', 1));

    expect($this->names->find(1, 'tpl a'))->toBe($first)
        ->and($this->names->find(3, 'TPL A'))->not->toBe($first)
        ->and($this->names->find(5, 'TPL A'))->toBeNull()
        ->and($this->names->parent(($this->group)('TPL A P1', 1)))->toBe($first)
        ->and($this->names->parent(($this->group)('MNJ B P1', 1)))->toBeNull()
        ->and($this->names->parent(($this->group)('TPL A P1', null)))->toBeNull();
});
