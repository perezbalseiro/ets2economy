<?php
/** Emblema de un banco. Van en línea porque llevan el color de cada uno. @var string $code */
$paths = [
    // Molino, libro, corona de teatro, máscara, escudo, cuadro, manzana con flecha, corchea, bombín y tres coronas
    'cervantes' => '<path d="M12 22h16l-3-14H15z"/><path d="M20 14L8 5M20 14l12-9M20 14L9 24M20 14l11 10M17 33v-6h6v6M11 33h18"/>',
    'goethe' => '<path d="M20 12c-4-3-8-4-13-4v21c5 0 9 1 13 4 4-3 8-4 13-4V8c-5 0-9 1-13 4zM20 12v21M11 14c2 0 4 .5 5.500 1.300M11 19c2 0 4 .5 5.500 1.300M29 14c-2 0-4 .5-5.500 1.300M29 19c-2 0-4 .5-5.500 1.300"/>',
    'shakespeare' => '<path d="M7 29L5 12l8 7 7-11 7 11 8-7-2 17zM7 33h26"/><circle cx="20" cy="24" r="1.500"/>',
    'moliere' => '<path d="M8 9c8 3 16 3 24 0v11c0 8-6 12-12 14C14 32 8 28 8 20z"/><path d="M13 17c1.500-1.500 3.500-1.500 5 0M22 17c1.500-1.500 3.500-1.500 5 0M14 24c3.500 3.500 8.500 3.500 12 0"/>',
    'azzurra' => '<path d="M20 6l13 4v10c0 7-6 11-13 14-7-3-13-7-13-14V10z"/><path d="M20 13l2 4.300 4.700.6-3.500 3.200.9 4.700-4.100-2.300-4.100 2.300.9-4.700-3.500-3.200 4.700-.6z"/>',
    'rembrandt' => '<path d="M6 8h28v24H6zM10.500 12.500h19v15h-19z"/><path d="M12 27l6-8 4 5 2.500-3 4 6"/><circle cx="24.500" cy="16.500" r="1.500"/>',
    'tell' => '<path d="M20 14c-7-4-12 1-11 8 1 6 5 11 8 11 1.500 0 2-1 3-1s1.500 1 3 1c3 0 7-5 8-11 1-7-4-12-11-8zM20 14c0-4 1-6 4-8"/><path d="M4 26l32-10M31 14l5 2-3 4.500"/>',
    'chopin' => '<path d="M15 29V9l16-3v20M15 14l16-3"/><ellipse cx="11" cy="29" rx="4" ry="3"/><ellipse cx="27" cy="26" rx="4" ry="3"/>',
    'magritte' => '<path d="M10 25c0-10 2-15 10-15s10 5 10 15M4 25c4 4 28 4 32 0M10 21c6 2 14 2 20 0"/>',
    'kronor' => '<path d="M14 16L12.500 7l4 3.500L20 5l3.500 5.500 4-3.500L26 16zM5 32L3.500 23l4 3.500L11 21l3.500 5.500 4-3.500L17 32zM23 32l-1.500-9 4 3.500L29 21l3.500 5.500 4-3.500L35 32z"/>',
]; ?>
<span class="bk-logo" style="--bank:<?= \Ets2Economy\Domain\Banks::ALL[$code]['colour'] ?>"><svg viewBox="0 0 40 40" width="40" height="40" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><?= $paths[$code] ?></svg></span>
