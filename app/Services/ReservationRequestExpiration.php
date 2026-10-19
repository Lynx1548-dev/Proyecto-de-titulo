<?php

namespace App\Services;

use App\Mail\ReservationRequestStatusMail;
use App\Models\ReservationRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

class ReservationRequestExpiration
{
    private const REJECTION_REASON = 'No se ha aprobado su solicitud porque venció el plazo de respuesta.';

    public function expireDue(): int
    {
        $timezone = config('reservation_requests.timezone');
        $now = now($timezone);
        $hours = $this->responseHours();
        $expired = 0;

        ReservationRequest::query()
            ->where('status', 'pending')
            ->where(function ($query) use ($now, $hours): void {
                $query->where('created_at', '<=', $now->copy()->subHours($hours)->utc())
                    ->orWhere(function ($query) use ($now): void {
                        $query->whereDate('start_date', '<=', $now->toDateString())
                            ->where('created_at', '<', $now->copy()->startOfDay()->utc());
                    });
            })
            ->orderBy('id')
            ->chunkById(100, function ($requests) use (&$expired, $now): void {
                foreach ($requests as $request) {
                    $expired += $this->expireRequest($request->id, $now);
                }
            });

        return $expired;
    }

    private function expireRequest(int $requestId, Carbon $now): int
    {
        return DB::transaction(function () use ($requestId, $now): int {
            $request = ReservationRequest::query()->whereKey($requestId)->lockForUpdate()->first();

            if (! $request || $request->status !== 'pending' || $this->deadline($request)->isAfter($now)) {
                return 0;
            }

            $request->update([
                'status' => 'rejected',
                'resolved_by_user_id' => null,
                'resolved_at' => now(),
                'resolution_source' => 'automatic_timeout',
                'rejection_reason' => self::REJECTION_REASON,
            ]);
            Mail::to($request->contact_email)->queue(new ReservationRequestStatusMail($request, ReservationRequestStatusMail::EXPIRED));

            return 1;
        }, attempts: 3);
    }

    private function deadline(ReservationRequest $request): Carbon
    {
        $timezone = config('reservation_requests.timezone');
        $createdAt = $request->created_at->copy()->timezone($timezone);
        $responseDeadline = $createdAt->copy()->addHours($this->responseHours());
        $pickupCutoff = Carbon::parse($request->start_date->toDateString(), $timezone)->startOfDay();

        return $pickupCutoff->greaterThan($createdAt) && $pickupCutoff->lessThan($responseDeadline)
            ? $pickupCutoff
            : $responseDeadline;
    }

    private function responseHours(): int
    {
        $hours = (int) config('reservation_requests.response_hours');

        if ($hours < 1) {
            throw new RuntimeException('RESERVATION_REQUEST_RESPONSE_HOURS debe ser mayor que cero.');
        }

        return $hours;
    }
}
