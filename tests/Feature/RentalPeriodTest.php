<?php

namespace Tests\Feature;

use App\Services\RentalPeriod;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RentalPeriodTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('America/Santiago')->setDate(2026, 10, 1)->setTime(8, 0));
    }

    #[DataProvider('validPeriods')]
    public function test_valid_periods_are_accepted(array $period): void
    {
        $this->assertEquals($period, RentalPeriod::validate($period));
    }

    public static function validPeriods(): array
    {
        return [
            'weekday boundaries' => [['start_date' => '2026-10-02', 'start_time' => '09:00', 'end_date' => '2026-10-02', 'end_time' => '18:00']],
            'half hour' => [['start_date' => '2026-10-02', 'start_time' => '09:30', 'end_date' => '2026-10-02', 'end_time' => '10:30']],
            'saturday boundaries' => [['start_date' => '2026-10-03', 'start_time' => '09:00', 'end_date' => '2026-10-03', 'end_time' => '14:00']],
            'sunday return' => [['start_date' => '2026-10-03', 'start_time' => '14:00', 'end_date' => '2026-10-04', 'end_time' => '21:00']],
            'sunday opening' => [['start_date' => '2026-10-03', 'start_time' => '14:00', 'end_date' => '2026-10-04', 'end_time' => '08:00']],
            'sunday half hour' => [['start_date' => '2026-10-03', 'start_time' => '14:00', 'end_date' => '2026-10-04', 'end_time' => '08:30']],
            'crossing holiday' => [['start_date' => '2026-10-09', 'start_time' => '18:00', 'end_date' => '2026-10-13', 'end_time' => '09:00']],
        ];
    }

    #[DataProvider('invalidPeriods')]
    public function test_invalid_periods_are_rejected(array $period): void
    {
        $this->expectException(ValidationException::class);
        RentalPeriod::validate($period);
    }

    public function test_catalog_rejects_times_outside_half_hour_intervals(): void
    {
        $this->get('/vehiculos?start_date=2026-10-02&end_date=2026-10-02&start_time=09:15&end_time=18:00')
            ->assertSessionHasErrors(['start_time' => 'Selecciona una hora en intervalos de 30 minutos.']);
    }

    public function test_catalog_search_without_times_shows_spanish_messages(): void
    {
        $this->get('/vehiculos?start_date=2026-10-02&end_date=2026-10-02')->assertSessionHasErrors([
            'start_time' => 'El campo hora de retiro es obligatorio.',
            'end_time' => 'El campo hora de devolución es obligatorio.',
        ]);
    }

    public static function invalidPeriods(): array
    {
        $period = ['start_date' => '2026-10-02', 'start_time' => '09:00', 'end_date' => '2026-10-02', 'end_time' => '18:00'];

        return [
            'pickup outside interval' => [array_replace($period, ['start_time' => '09:15'])],
            'return outside interval' => [array_replace($period, ['end_time' => '17:45'])],
            'before opening' => [array_replace($period, ['start_time' => '08:59'])],
            'after closing' => [array_replace($period, ['end_time' => '18:01'])],
            'saturday after closing' => [array_replace($period, ['end_date' => '2026-10-03', 'end_time' => '14:01'])],
            'sunday pickup' => [array_replace($period, ['start_date' => '2026-10-04', 'end_date' => '2026-10-05'])],
            'sunday before opening' => [array_replace($period, ['end_date' => '2026-10-04', 'end_time' => '07:30'])],
            'holiday' => [array_replace($period, ['end_date' => '2026-10-12'])],
            'unknown year' => [array_replace($period, ['end_date' => '2029-01-02'])],
            'past pickup' => [array_replace($period, ['start_date' => '2026-09-30', 'start_time' => '09:00'])],
            'equal times' => [array_replace($period, ['end_time' => '09:00'])],
            'return before pickup on same day' => [array_replace($period, ['start_time' => '13:30', 'end_time' => '13:00'])],
        ];
    }
}
