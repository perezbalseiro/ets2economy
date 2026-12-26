<?php
declare(strict_types=1);

namespace Ets2Economy\Domain;

/**
 * Cifras que equilibran el juego. Todas las tareas que cobran o pagan parten de aquí.
 *
 * Referencia: 1.000 km son más o menos una hora real de juego. Cada 4.200 km, que es un mes de juego con todos los descansos
 * dentro de los viajes, quedan limpios unos 2.900 v€ a un asalariado con el carnet C, 4.000 con el C+E y 5.900 con camión propio,
 * antes de la cuota o el alquiler. Con portes cortos el reloj de la web avanza menos y en un mes caben hasta unos 11.000 km.
 */
final class Economy
{
    /** Un mes para cuotas y alquileres: 7 días del reloj del jugador (players.game_time_min). Nunca se cuenta tiempo real. */
    public const MONTH_MIN = 7 * 1440;
    /** Un año para seguros e intereses: 12 meses. */
    public const YEAR_MIN = 12 * self::MONTH_MIN;

    /** Parte del flete que cobra quien conduce el camión de la empresa, que paga todos los gastos. */
    public const DRIVER_SHARE = 0.45;
    /** Los portes al extranjero y de larga distancia se pagan un 10 % más. */
    public const INTERNATIONAL_BONUS = 1.10;
    /** Lo menos que vale un flete. */
    public const MIN_FREIGHT_CENTS = 12000;

    /** Gasóleo sin IVA, en céntimos por litro. */
    public const FUEL_CENTS_L = 135;
    /** Consumo si no llegan muestras del programa, y el mínimo que se acepta como real (litros por km). */
    public const FUEL_L_KM = 0.32;
    public const FUEL_MIN_L_KM = 0.15;

    /** Reparar un daño cuesta esta parte del precio de la pieza por el daño que tenga. */
    public const REPAIR_FACTOR = 0.25;
    /** Los daños a un vehículo ajeno no descuentan más que esta parte del pago del trabajo. */
    public const DAMAGE_CAP = 0.30;

    /**
     * Multas en céntimos, por el código que envía ETS2. Son importes del orden de los españoles con la reducción por pronto pago;
     * los del juego no se usan. Las paga siempre el conductor.
     */
    private const FINES = [
        'crash' => 10000, 'avoid_sleeping' => 25000, 'wrong_way' => 25000, 'speeding_camera' => 5000, 'speeding' => 10000,
        'no_lights' => 4000, 'red_signal' => 10000, 'avoid_weighing' => 20000, 'illegal_trailer' => 25000, 'avoid_inspection' => 20000,
        'illegal_border_crossing' => 25000, 'hard_shoulder_violation' => 10000, 'damaged_vehicle_usage' => 10000,
    ];
    private const OTHER_FINE = 5000;

    public static function fine(string $offence): int
    {
        return self::FINES[$offence] ?? self::OTHER_FINE;
    }

    /** Lo que cobra el conductor por un flete: entero con camión propio o alquilado, y su parte con el de la empresa. */
    public static function pay(int $freightCents, bool $ownTruck): int
    {
        return $ownTruck ? $freightCents : (int) round($freightCents * self::DRIVER_SHARE);
    }

    /** Gasóleo de un viaje, en céntimos. */
    public static function fuel(float $km, ?float $litres = null): int
    {
        $litres = $litres === null || $litres <= 0 ? $km * self::FUEL_L_KM : max($litres, $km * self::FUEL_MIN_L_KM);
        return (int) round($litres * self::FUEL_CENTS_L);
    }
}
