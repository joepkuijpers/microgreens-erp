<?php
/**
 * Organic-gate conform Skal: biologisch zaad is verplicht wanneer beschikbaar.
 * - CERTIFIED + geldig certificaat  -> biologisch, direct toegestaan.
 * - NOT_AVAILABLE + reden            -> SKAL-derogatie, legitiem, géén afwijking.
 * - overig (CONVENTIONAL / verlopen) -> conventioneel spoor, mits expliciet bevestigd.
 * Geen stilzwijgende blokkade.
 *
 * @return array ['allowed'=>bool,'conventional'=>bool,'reason'=>string]
 */
function organicGateEvaluate(array $seed, bool $confirmedConventional): array {
    // SKAL-derogatie: bio-zaad niet beschikbaar = legitiem, géén afwijking
    if (($seed['organic_status'] ?? '') === 'NOT_AVAILABLE'
        && !empty($seed['unavailable_reason'])) {
        return ['allowed' => true, 'conventional' => false, 'reason' => ''];
    }

    $certified = ($seed['organic_status'] === 'CERTIFIED');
    $validCert = empty($seed['certificate_valid_until'])
                 || $seed['certificate_valid_until'] >= date('Y-m-d');

    if ($certified && $validCert) {
        return ['allowed' => true, 'conventional' => false, 'reason' => ''];
    }

    // Niet biologisch geldig -> conventioneel spoor, mits bevestigd.
    $why = !$certified
        ? "status '{$seed['organic_status']}'"
        : "certificaat verlopen ({$seed['certificate_valid_until']})";

    if (!$confirmedConventional) {
        return [
            'allowed' => false, 'conventional' => true,
            'reason' => "Zaad is niet biologisch geldig ($why). Bevestig expliciet om conventioneel zaad te gebruiken.",
        ];
    }
    return [
        'allowed' => true, 'conventional' => true,
        'reason' => "Conventioneel zaad gebruikt ($why), bevestigd door gebruiker.",
    ];
}