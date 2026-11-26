<?php

use App\Domains\Accounting\Services\EtatsFinanciers\Plages;

it('analyse les plages, les signes et les filtres', function () {
    expect(Plages::analyser('22:23, -282, 41(D), 419(c)'))->toBe([
        ['de' => '22', 'a' => '23', 'signe' => 1, 'filtre' => null],
        ['de' => '282', 'a' => '282', 'signe' => -1, 'filtre' => null],
        ['de' => '41', 'a' => '41', 'signe' => 1, 'filtre' => 'D'],
        ['de' => '419', 'a' => '419', 'signe' => 1, 'filtre' => 'C'],
    ])->and(Plages::analyser(''))->toBe([]);
});

it('rejette une plage mal formée', function (string $texte) {
    expect(fn () => Plages::analyser($texte))->toThrow(InvalidArgumentException::class);
})->with(['22-23', 'AB', '41(X)', '22::23']);

it('teste l’appartenance par préfixe', function (string $plage, string $compte, bool $attendu) {
    expect(Plages::contient(Plages::analyser($plage)[0], $compte))->toBe($attendu);
})->with([
    ['22:23', '2281', true],
    ['22:23', '232', true],
    ['22:23', '24', false],
    ['22:23', '2', false],
    ['6:7', '707', true],
    ['600:606', '607', false],
    ['600:606', '6061', true],
    ['41', '411', true],
    ['41', '4', false],
]);

it('analyse les formules de total', function () {
    expect(Plages::formule('AC1 + ac2 - AC3'))->toBe([[1, 'AC1'], [1, 'AC2'], [-1, 'AC3']]);
    expect(fn () => Plages::formule('AC1 * 2'))->toThrow(InvalidArgumentException::class);
});
