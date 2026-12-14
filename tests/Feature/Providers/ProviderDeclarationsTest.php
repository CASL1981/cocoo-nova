<?php

use App\Enums\PersonType;
use App\Support\ProviderDeclarations;

it('entrega las declaraciones de cada formato vigente con su texto completo', function (): void {
    $legal = ProviderDeclarations::for(PersonType::Legal);
    $natural = ProviderDeclarations::for(PersonType::Natural);

    // Mecanismos electrónicos en ambos (V10 y V11); centrales de riesgo se quitó (2026-12-11).
    expect(array_keys($legal))->toBe(['accepts_truthfulness', 'accepts_data_processing', 'accepts_information_received', 'accepts_funds_origin', 'accepts_electronic_means'])
        ->and(array_keys($natural))->toContain('accepts_electronic_means')->not->toContain('accepts_risk_bureau')
        // Cada formato físico indica su propio correo para el tratamiento de datos.
        ->and($legal['accepts_data_processing']['text'])->toContain('thcalidad@coodescor.org.co')->not->toContain(':email')->not->toContain(':company')->not->toContain(':website')->not->toContain(':address')
        ->and($natural['accepts_data_processing']['text'])->toContain('contratacion@coodescor.org.co')
        ->and($legal['accepts_truthfulness']['text'])->toStartWith('Certifico que toda la información')
        ->and($legal['accepts_electronic_means']['text'])->toStartWith('Autorización expresa');

    // El PDF usa la redacción literal: la última del natural va en la misma línea de la casilla, y ya no lleva centrales de riesgo.
    $pdf = ProviderDeclarations::forPdf(PersonType::Natural);
    expect($pdf['accepts_electronic_means']['label'])->toBeNull()
        ->and(collect($pdf)->pluck('text')->implode(' '))->not->toContain('centrales de riesgo');
});
