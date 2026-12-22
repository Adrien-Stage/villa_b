<?php

namespace App\Services\Reprise;

use App\Enums\BookingStatus;
use App\Enums\RoomStatus;
use App\Models\Booking;
use App\Models\CashRegisterSession;
use App\Models\Customer;
use App\Models\FolioItem;
use App\Models\HousekeepingAssignment;
use App\Models\HousekeepingLog;
use App\Models\HousekeepingTeam;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PointOfSale;
use App\Models\RecoveryItem;
use App\Models\Room;
use App\Models\User;
use App\Services\CheckOutService;
use App\Services\TaxationService;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * Application des pièces de reprise Hébergement & Housekeeping.
 */
class RepriseHebergementApplier
{
    public function __construct(
        private readonly RepriseCaseService $cases,
        private readonly CheckOutService $checkOutService,
        private readonly TaxationService $taxation,
    ) {}

    /** @return array{target_type: string, target_id: int} */
    public function apply(RecoveryItem $item, User $actor): array
    {
        return match ($item->document_type) {
            RecoveryItem::DOC_FUTURE_BOOKING => $this->applyFutureBooking($item, $actor),
            RecoveryItem::DOC_OPEN_STAY,
            RecoveryItem::DOC_STAY_CHECKIN => $this->applyOpenStayOrCheckin($item, $actor),
            RecoveryItem::DOC_STAY_CHECKOUT => $this->applyCheckout($item, $actor),
            RecoveryItem::DOC_STAY_PAYMENT => $this->applyStayPayment($item, $actor),
            RecoveryItem::DOC_HOUSEKEEPING_TASK => $this->applyHousekeeping($item, $actor),
            default => throw new InvalidArgumentException("Type hébergement non supporté : {$item->document_type}"),
        };
    }

    private function applyFutureBooking(RecoveryItem $item, User $actor): array
    {
        $payload = $item->payload ?? [];
        $room = $this->requireRoom($item->source_origin, $payload['room_number'] ?? null);
        $customer = $this->findOrCreateCustomer($item->source_origin, $payload);

        $checkIn = Carbon::parse($payload['check_in']);
        $checkOut = Carbon::parse($payload['check_out']);
        $nights = max(1, (int) $checkIn->diffInDays($checkOut));

        $this->assertNoRoomOverlap($room, $checkIn, $checkOut);

        $rateCents = $this->cents($payload['price_per_night_fcfa'] ?? 0);
        $totalRoom = $nights * $rateCents;
        $depositCents = $this->cents($payload['deposit_paid_fcfa'] ?? 0);
        $taxCents = $this->taxation->breakdown($totalRoom)->vat;

        $booking = Booking::create([
            'room_id' => $room->id,
            'customer_id' => $customer->id,
            'booking_number' => $this->uniqueBookingNumber($item->external_reference),
            'status' => BookingStatus::CONFIRMED,
            'check_in' => $checkIn->toDateString(),
            'check_out' => $checkOut->toDateString(),
            'total_nights' => $nights,
            'price_per_night' => $rateCents,
            'total_room_amount' => $totalRoom,
            'extras_amount' => 0,
            'tax_amount' => $taxCents,
            'discount_amount' => 0,
            'total_amount' => $totalRoom,
            'deposit_amount' => $depositCents,
            'paid_amount' => 0,
            'balance_due' => max(0, $totalRoom),
            'source' => $payload['source'] ?? 'reprise',
            'special_requests' => $this->repriseNote($item, $payload['notes'] ?? null),
            'created_by' => $actor->id,
        ]);

        FolioItem::create([
            'booking_id' => $booking->id,
            'customer_id' => $customer->id,
            'type' => FolioItem::TYPE_ROOM,
            'description' => "Hébergement repris — {$nights} nuit(s)",
            'quantity' => $nights,
            'unit_price' => $rateCents,
            'total_price' => $totalRoom,
            'recorded_by' => $actor->id,
            'occurred_at' => $item->real_occurred_at ?? $checkIn,
        ]);

        if ($depositCents > 0) {
            Payment::create([
                'booking_id' => $booking->id,
                'point_of_sale_id' => PointOfSale::defaultHebergementId(),
                'customer_id' => $customer->id,
                'payment_origin' => Payment::ORIGIN_ACOMPTE_RESERVATION,
                'cash_register_session_id' => null,
                'amount' => $depositCents,
                'currency' => 'XAF',
                'method' => $payload['payment_method'] ?? 'cash',
                'status' => 'completed',
                'reference' => $item->external_reference.'-AC',
                'external_reference' => $item->external_reference.'-AC',
                'paid_at' => $item->real_occurred_at ?? now(),
                'processed_by' => $actor->id,
                'notes' => "Acompte historique repris (hors caisse courante) — dossier #{$item->recovery_case_id}",
            ]);
            $this->checkOutService->recalculateTotals($booking);
        }

        return ['target_type' => Booking::class, 'target_id' => $booking->id];
    }

    private function applyOpenStayOrCheckin(RecoveryItem $item, User $actor): array
    {
        $payload = $item->payload ?? [];
        $room = $this->requireRoom($item->source_origin, $payload['room_number'] ?? null);
        $customer = $this->findOrCreateCustomer($item->source_origin, $payload);

        $checkIn = Carbon::parse($payload['check_in'] ?? $item->business_date ?? today());
        $checkOut = Carbon::parse($payload['check_out'] ?? $checkIn->copy()->addDay());
        $nights = max(1, (int) $checkIn->diffInDays($checkOut));

        $this->assertNoRoomOverlap($room, $checkIn, $checkOut);

        $rateCents = $this->cents($payload['price_per_night_fcfa'] ?? 0);
        $extrasCents = $this->cents($payload['extras_fcfa'] ?? 0);
        $depositCents = $this->cents($payload['deposit_paid_fcfa'] ?? 0);
        $totalRoom = $nights * $rateCents;
        $totalAmount = $totalRoom + $extrasCents;
        $taxCents = $this->taxation->breakdown($totalAmount)->vat;
        $occurredAt = $item->real_occurred_at ?? $checkIn;

        $booking = Booking::create([
            'room_id' => $room->id,
            'customer_id' => $customer->id,
            'booking_number' => $this->uniqueBookingNumber($item->external_reference),
            'status' => BookingStatus::CHECKED_IN,
            'check_in' => $checkIn->toDateString(),
            'check_out' => $checkOut->toDateString(),
            'actual_check_in' => $occurredAt,
            'total_nights' => $nights,
            'price_per_night' => $rateCents,
            'total_room_amount' => $totalRoom,
            'extras_amount' => $extrasCents,
            'tax_amount' => $taxCents,
            'discount_amount' => 0,
            'total_amount' => $totalAmount,
            'deposit_amount' => $depositCents,
            'paid_amount' => 0,
            'balance_due' => max(0, $totalAmount),
            'source' => $payload['source'] ?? 'reprise',
            'special_requests' => $this->repriseNote($item, $payload['notes'] ?? null),
            'created_by' => $actor->id,
            'checked_in_by' => $actor->id,
        ]);

        FolioItem::create([
            'booking_id' => $booking->id,
            'customer_id' => $customer->id,
            'type' => FolioItem::TYPE_ROOM,
            'description' => "Hébergement repris — {$nights} nuit(s)",
            'quantity' => $nights,
            'unit_price' => $rateCents,
            'total_price' => $totalRoom,
            'recorded_by' => $actor->id,
            'occurred_at' => $occurredAt,
        ]);

        if ($extrasCents > 0) {
            FolioItem::create([
                'booking_id' => $booking->id,
                'customer_id' => $customer->id,
                'type' => FolioItem::TYPE_OTHER,
                'description' => 'Prestations / extras antérieurs repris',
                'quantity' => 1,
                'unit_price' => $extrasCents,
                'total_price' => $extrasCents,
                'recorded_by' => $actor->id,
                'occurred_at' => $occurredAt,
            ]);
        }

        if ($depositCents > 0) {
            // Pour un séjour ouvert à la bascule, l'acompte déjà encaissé avant bascule
            // solde le reste dû client sans gonfler la session de caisse courante.
            $sessionId = ($item->cash_handling === RecoveryItem::CASH_OPEN_SESSION && ($payload['payment_method'] ?? 'cash') === 'cash')
                ? CashRegisterSession::query()->where('status', 'open')->value('id')
                : null;

            Payment::create([
                'booking_id' => $booking->id,
                'point_of_sale_id' => PointOfSale::defaultHebergementId(),
                'customer_id' => $customer->id,
                'payment_origin' => Payment::ORIGIN_SEJOUR_NUITEES,
                'cash_register_session_id' => $sessionId,
                'amount' => $depositCents,
                'currency' => 'XAF',
                'method' => $payload['payment_method'] ?? 'cash',
                'status' => 'completed',
                'reference' => $item->external_reference.'-DEP',
                'external_reference' => $item->external_reference.'-DEP',
                'paid_at' => $occurredAt,
                'processed_by' => $actor->id,
                'notes' => 'Acompte / encaissement antérieur repris (bascule / panne)',
            ]);
            $this->checkOutService->recalculateTotals($booking);
        }

        $room->update(['status' => RoomStatus::OCCUPIED]);

        return ['target_type' => Booking::class, 'target_id' => $booking->id];
    }

    private function applyCheckout(RecoveryItem $item, User $actor): array
    {
        $payload = $item->payload ?? [];
        $booking = Booking::where('booking_number', trim((string) ($payload['booking_number'] ?? '')))->firstOrFail();

        $occurredAt = $item->real_occurred_at ?? now();
        if (! $booking->actual_check_out) {
            $booking->update(['actual_check_out' => $occurredAt]);
        }

        $this->checkOutService->recalculateTotals($booking);
        $booking->refresh();

        $invoice = Invoice::query()
            ->where('booking_id', $booking->id)
            ->where('kind', Invoice::KIND_SEJOUR)
            ->first();

        if (! $invoice) {
            $invoice = Invoice::create([
                'kind' => Invoice::KIND_SEJOUR,
                'booking_id' => $booking->id,
                'customer_id' => $booking->customer_id,
                'invoice_number' => 'FAC-REC-'.$booking->id,
                'invoice_date' => ($item->business_date ?? today())->toDateString(),
                'subtotal' => max(0, (int) $booking->total_amount - (int) $booking->tax_amount - (int) $booking->tourist_tax_amount),
                'tax_amount' => (int) $booking->tax_amount,
                'tourist_tax_amount' => (int) $booking->tourist_tax_amount,
                'total_amount' => (int) $booking->total_amount,
                'paid_amount' => (int) $booking->paid_amount,
                'balance_due' => (int) $booking->balance_due,
                'status' => $booking->balance_due <= 0 ? 'paid' : 'sent',
                'internal_notes' => $this->repriseNote($item, 'Facture générée lors de la reprise de check-out'),
            ]);
        }

        $booking->update([
            'status' => BookingStatus::CHECKED_OUT,
            'checked_out_by' => $actor->id,
            'actual_check_out' => $occurredAt,
        ]);

        // Ne pas écraser le statut si une nouvelle réservation occupe déjà la chambre depuis la panne.
        $reoccupied = Booking::query()
            ->where('room_id', $booking->room_id)
            ->where('id', '!=', $booking->id)
            ->where('status', BookingStatus::CHECKED_IN->value)
            ->exists();
        if (! $reoccupied && $booking->room) {
            $booking->room->update(['status' => RoomStatus::DIRTY]);
        }

        return ['target_type' => Invoice::class, 'target_id' => $invoice->id];
    }

    private function applyStayPayment(RecoveryItem $item, User $actor): array
    {
        $payload = $item->payload ?? [];
        $booking = Booking::where('booking_number', trim((string) ($payload['booking_number'] ?? '')))->firstOrFail();

        $method = $payload['payment_method'] ?? 'cash';
        $sessionId = ($method === 'cash' && $item->cash_handling === RecoveryItem::CASH_OPEN_SESSION)
            ? CashRegisterSession::query()->where('status', 'open')->value('id')
            : null;

        $payment = Payment::create([
            'booking_id' => $booking->id,
            'point_of_sale_id' => PointOfSale::defaultHebergementId(),
            'customer_id' => $booking->customer_id,
            'payment_origin' => Payment::ORIGIN_SEJOUR_NUITEES,
            'cash_register_session_id' => $sessionId,
            'amount' => $item->amount_cents,
            'currency' => 'XAF',
            'method' => $method,
            'status' => 'completed',
            'reference' => $item->external_reference,
            'external_reference' => $item->external_reference,
            'paid_at' => $item->real_occurred_at ?? now(),
            'processed_by' => $actor->id,
            'notes' => $this->repriseNote($item, $payload['notes'] ?? null),
        ]);

        $this->checkOutService->recalculateTotals($booking);

        return ['target_type' => Payment::class, 'target_id' => $payment->id];
    }

    private function applyHousekeeping(RecoveryItem $item, User $actor): array
    {
        $payload = $item->payload ?? [];
        $room = $this->requireRoom($item->source_origin, $payload['room_number'] ?? null);
        $occurredAt = $item->real_occurred_at ?? now();
        $kind = ($payload['kind'] ?? 'depart') === HousekeepingAssignment::KIND_RECOUCHE
            ? HousekeepingAssignment::KIND_RECOUCHE
            : HousekeepingAssignment::KIND_DEPART;

        $teamId = ! empty($payload['housekeeping_team_id'])
            ? (int) $payload['housekeeping_team_id']
            : HousekeepingTeam::query()->where('is_active', true)->value('id');
        if (! $teamId) {
            $team = HousekeepingTeam::firstOrCreate(
                ['code' => 'REPRISE'],
                ['name' => 'Équipe Reprise', 'is_active' => true]
            );
            $teamId = $team->id;
        }

        $assignment = HousekeepingAssignment::create([
            'housekeeping_team_id' => $teamId,
            'room_id' => $room->id,
            'kind' => $kind,
            'status' => 'completed',
            'assigned_at' => $occurredAt,
            'started_at' => $occurredAt,
            'completed_at' => $occurredAt,
            'assigned_by' => $actor->id,
            'started_by' => $actor->id,
            'completed_by' => $actor->id,
            'notes' => $this->repriseNote($item, $payload['notes'] ?? null),
        ]);

        HousekeepingLog::create([
            'room_id' => $room->id,
            'housekeeping_assignment_id' => $assignment->id,
            'housekeeping_team_id' => $teamId,
            'user_id' => $actor->id,
            'action' => $payload['action'] ?? HousekeepingLog::CLEANED,
            'details' => $this->repriseNote($item, $payload['notes'] ?? null),
            'occurred_at' => $occurredAt,
        ]);

        // Ne met la chambre à propre/contrôlée que si elle est encore sale et non réoccupée.
        if ($room->status === RoomStatus::DIRTY) {
            $room->update(['status' => RoomStatus::CLEAN]);
        }

        return ['target_type' => HousekeepingAssignment::class, 'target_id' => $assignment->id];
    }

    private function requireRoom(string $origin, ?string $roomRef): Room
    {
        $room = $this->cases->resolveRoom($origin, $roomRef);
        if (! $room) {
            throw new InvalidArgumentException("Chambre introuvable : {$roomRef}");
        }

        return $room;
    }

    private function assertNoRoomOverlap(Room $room, Carbon $in, Carbon $out): void
    {
        $conflict = Booking::query()
            ->where('room_id', $room->id)
            ->whereIn('status', [BookingStatus::CONFIRMED->value, BookingStatus::CHECKED_IN->value])
            ->whereDate('check_in', '<', $out->toDateString())
            ->whereDate('check_out', '>', $in->toDateString())
            ->first();

        if ($conflict) {
            throw new InvalidArgumentException(
                "Conflit de disponibilité sur la chambre {$room->number} avec {$conflict->booking_number}."
            );
        }
    }

    private function findOrCreateCustomer(string $origin, array $payload): Customer
    {
        $existing = $this->cases->resolveCustomer(
            $origin,
            $payload['customer_external_ref'] ?? null,
            $payload['customer_phone'] ?? null,
            $payload['customer_email'] ?? null
        );
        if ($existing) {
            return $existing;
        }

        return Customer::create([
            'first_name' => trim((string) ($payload['customer_first_name'] ?? 'Client')),
            'last_name' => trim((string) ($payload['customer_last_name'] ?? 'Repris')),
            'phone' => ! empty($payload['customer_phone']) ? trim((string) $payload['customer_phone']) : null,
            'email' => ! empty($payload['customer_email']) ? trim((string) $payload['customer_email']) : null,
            'notes' => "Créé par reprise depuis {$origin}",
        ]);
    }

    private function uniqueBookingNumber(string $externalRef): string
    {
        $clean = mb_substr($externalRef, 0, 40);
        if (! Booking::where('booking_number', $clean)->exists()) {
            return $clean;
        }

        return mb_substr($clean, 0, 30).'-'.random_int(100, 999);
    }

    private function cents(mixed $fcfa): int
    {
        $clean = str_replace([' ', ','], ['', '.'], trim((string) $fcfa));
        if ($clean === '' || ! is_numeric($clean)) {
            return 0;
        }

        return (int) round(((float) $clean) * 100);
    }

    private function repriseNote(RecoveryItem $item, ?string $note): string
    {
        $author = $item->paper_author_name ? " | Auteur papier : {$item->paper_author_name}" : '';

        return trim(($note ? $note.' — ' : '')."Reprise {$item->external_reference}{$author}");
    }
}
