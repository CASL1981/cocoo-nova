<?php

use App\Enums\PersonType;
use App\Support\ProviderDeclarations;

it('entrega las declaraciones de cada formato vigente con su texto completo', function (): void {
    $legal = ProviderDeclarations::for(PersonType::Legal);
    $natural = ProviderDeclarations::for(PersonType::Natural);

    // Mecanismos electrónicos en ambos (V10 y V11); centrales de riesgo solo en el natural.
    expect(array_keys($legal))->toBe(['accepts_truthfulness', 'accepts_data_processing', 'accepts_information_received', 'accepts_funds_origin', 'accepts_electronic_means'])
        ->and(array_keys($natural))->toContain('accepts_electronic_means', 'accepts_risk_bureau')
        // Cada formato físico indica su propio correo para el tratamiento de datos.
        ->and($legal['accepts_data_processing']['text'])->toContain('thcalidad@coodescor.org.co')->not->toContain(':email')->not->toContain(':company')->not->toContain(':website')->not->toContain(':address')
        ->and($natural['accepts_data_processing']['text'])->toContain('contratacion@coodescor.org.co')
        ->and($legal['accepts_truthfulness']['text'])->toStartWith('Certifico que toda la información')
        ->and($legal['accepts_electronic_means']['text'])->toStartWith('Autorización expresa');

    // El PDF usa la redacción literal: las dos últimas del natural van en la misma línea de la casilla.
    expect(ProviderDeclarations::forPdf(PersonType::Natural)['accepts_risk_bureau']['label'])->toBeNull();
});
