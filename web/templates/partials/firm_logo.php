<?php /** @var \Ets2Economy\Web\View $this */
// Emblema de una financiera, con el color de su clase firm--código. $code: clave de Lenders::ALL.
$marks = [
    // El cierzo: rachas de viento
    'cierzo' => '<path d="M8 20h27a6 6 0 1 0-6-6M8 28h40a7 7 0 1 1-7 7M8 36h18a6 6 0 1 1-6 6"/>',
    // Un molino sobre el agua
    'polder' => '<path d="M27 46l3-20h4l3 20M32 24L20 12M32 24l12-12M32 24L20 36M32 24l12 12M10 52q5.5-4 11 0t11 0 11 0 11 0"/>',
    // Una patata
    'pyra' => '<path d="M17 21c7-10 24-11 31-1s3 26-9 30-25-1-28-11c-2-7 2-12 6-18z"/><path d="M25 26l3 2M39 24l-2 3M23 38l3-1M37 38l3 2"/>',
    // Un puente sobre el canal
    'navigli' => '<path d="M8 40V30q24-20 48 0v10M18 40a14 11 0 0 1 28 0M8 48q6-4 12 0t12 0 12 0 12 0"/>',
    // Una coca de la Hansa
    'hansekontor' => '<path d="M10 38h44l-6 12H16zM32 38V10M20 16h24v15H20zM32 10l7 2"/>',
];
?>
<span class="firm__logo" aria-hidden="true"><svg viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"><?= $marks[$code] ?? '' ?></svg></span>
