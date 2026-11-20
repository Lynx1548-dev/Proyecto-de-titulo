<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class RentalPeriod
{
    private const HOLIDAYS = [
        2026 => ['01-01', '04-03', '04-04', '05-01', '05-21', '06-21', '06-29', '07-16', '08-15', '09-18', '09-19', '10-12', '10-31', '11-01', '12-08', '12-25'],
        2027 => ['01-01', '03-26', '03-27', '05-01', '05-21', '06-21', '06-28', '07-16', '08-15', '09-17', '09-18', '09-19', '10-11', '10-31', '11-01', '12-08', '12-25'],
        2028 => ['01-01', '04-14', '04-15', '05-01', '05-21', '06-20', '06-26', '07-09', '07-16', '08-15', '09-18', '09-19', '10-09', '10-27', '10-29', '11-01', '12-08', '12-25'],
    ];

    /** First date from `$now` that still has a pickup slot, or null once the holiday calendar runs out. */
    public static function nextPickupDate(Carbon $now): ?string
    {
        $date = $now->copy();

        while (isset(self::HOLIDAYS[$date->year])) {
            if (! $date->isSunday()
                && ! in_array($date->format('m-d'), self::HOLIDAYS[$date->year], true)
                && $date->format('H:i') < self::closingTime($date)) {
                return $date->toDateString();
            }

            $date->addDay()->startOfDay();
        }

        return null;
    }

    /** @return array{start_date: string, end_date: string, start_time: string, end_time: string} */
    public static function validate(array $data): array
    {
        $period = Validator::make($data, [
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i'],
        ])->validate();

        $timezone = 'America/Santiago';
        $start = Carbon::createFromFormat('!Y-m-d H:i', $period['start_date'].' '.$period['start_time'], $timezone);
        $end = Carbon::createFromFormat('!Y-m-d H:i', $period['end_date'].' '.$period['end_time'], $timezone);
        if ($start->format('Y-m-d H:i') !== $period['start_date'].' '.$period['start_time'] || $end->format('Y-m-d H:i') !== $period['end_date'].' '.$period['end_time']) {
            throw ValidationException::withMessages(['start_time' => 'Selecciona fechas y horas válidas en Chile.']);
        }
        self::ensureAllowed($start, true);
        self::ensureAllowed($end, false);
        if ($start->lessThanOrEqualTo(now($timezone))) {
            throw ValidationException::withMessages(['start_time' => 'El retiro debe ser en el futuro.']);
        }
        if ($end->lessThanOrEqualTo($start)) {
            throw ValidationException::withMessages(['end_time' => 'La devolución debe ser posterior al retiro.']);
        }

        return $period;
    }

    private static function ensureAllowed(Carbon $date, bool $pickup): void
    {
        $field = $pickup ? 'start_time' : 'end_time';
        $holidays = self::HOLIDAYS[$date->year] ?? null;
        if ($holidays === null) {
            throw ValidationException::withMessages([$field => 'No hay calendario de feriados disponible para ese año.']);
        }
        if (in_array($date->format('m-d'), $holidays, true)) {
            throw ValidationException::withMessages([$field => 'No se permiten retiros ni devoluciones en feriados.']);
        }
        if ($date->isSunday() && $pickup) {
            throw ValidationException::withMessages([$field => 'No se permiten retiros los domingos.']);
        }
        $opening = $date->isSunday() ? '08:00' : '09:00';
        if ($date->format('H:i') < $opening || $date->format('H:i') > self::closingTime($date)) {
            throw ValidationException::withMessages([$field => 'La hora seleccionada está fuera del horario permitido.']);
        }
        if (! in_array($date->minute, [0, 30], true)) {
            throw ValidationException::withMessages([$field => 'Selecciona una hora en intervalos de 30 minutos.']);
        }
    }

    private static function closingTime(Carbon $date): string
    {
        return $date->isSunday() ? '21:00' : ($date->isSaturday() ? '14:00' : '18:00');
    }
}
