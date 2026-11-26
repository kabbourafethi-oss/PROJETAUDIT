<?php

use App\Domains\Accounting\Services\Lettrage\CodeLettrage;

it('enchaîne les codes de lettrage AA → AZ → BA → ZZ → AAA', function () {
    expect(CodeLettrage::suivant(null))->toBe('AA')
        ->and(CodeLettrage::suivant('AA'))->toBe('AB')
        ->and(CodeLettrage::suivant('AZ'))->toBe('BA')
        ->and(CodeLettrage::suivant('ZZ'))->toBe('AAA')
        ->and(CodeLettrage::suivant('AAZ'))->toBe('ABA');
});

it('convertit rang et code de façon réversible', function () {
    foreach ([0, 25, 26, 675, 676, 1000, 18000] as $rang) {
        expect(CodeLettrage::rang(CodeLettrage::depuisRang($rang)))->toBe($rang);
    }
});
