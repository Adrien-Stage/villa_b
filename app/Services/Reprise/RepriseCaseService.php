<?php

namespace App\Services\Reprise;

use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\RecoveryAttachment;
use App\Models\RecoveryCase;
use App\Models\RecoveryItem;
use App\Models\RecoveryMapping;
use App\Models\RecoveryRegister;
use App\Models\Room;
use App\Models\ShopProduct;
use App\Models\StockItem;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Orchestration du socle de reprise des données (dossiers, carnets papier,
 * pièces justificatives privées et tables de correspondance).
 */
class RepriseCaseService
{
    public function createCase(array $data, User $actor): RecoveryCase
    {
        return DB::transaction(function () use ($data, $actor): RecoveryCase {
            $type = $data['type'] ?? RecoveryCase::TYPE_OUTAGE;
            if (! array_key_exists($type, RecoveryCase::TYPES)) {
                throw new InvalidArgumentException("Type de dossier inconnu : {$type}");
            }

            $prefix = $type === RecoveryCase::TYPE_MIGRATION ? 'MIG' : 'PAN';
            $year = now()->format('Y');
            $seq = RecoveryCase::whereYear('created_at', $year)->count() + 1;
            $reference = sprintf('%s-%s-%04d', $prefix, $year, $seq);

            while (RecoveryCase::where('reference', $reference)->exists()) {
                $seq++;
                $reference = sprintf('%s-%s-%04d', $prefix, $year, $seq);
            }

            $services = array_values(array_filter(
                (array) ($data['services'] ?? array_keys(RecoveryCase::SERVICES)),
                fn ($s) => array_key_exists($s, RecoveryCase::SERVICES)
            ));
            if ($services === []) {
                $services = array_keys(RecoveryCase::SERVICES);
            }

            $case = RecoveryCase::create([
                'reference' => $reference,
                'type' => $type,
                'title' => trim((string) $data['title']),
                'source_system' => trim((string) ($data['source_system'] ?: ($type === RecoveryCase::TYPE_MIGRATION ? 'migration_legacy' : 'papier_panne'))),
                'timezone' => $data['timezone'] ?? 'Africa/Douala',
                'cutover_at' => $data['cutover_at'] ?? null,
                'period_start_at' => $data['period_start_at'] ?? null,
                'period_end_at' => $data['period_end_at'] ?? null,
                'services' => $services,
                'status' => RecoveryCase::STATUS_DRAFT,
                'reference_totals' => $this->normalizeReferenceTotals($data['reference_totals'] ?? []),
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->id,
            ]);

            AuditLog::record(
                $actor->id,
                'reprise_action',
                "Ouverture du dossier de reprise {$case->reference} ({$case->title})",
                'reprise',
                [
                    'recovery_case_id' => $case->id,
                    'reference' => $case->reference,
                    'type' => $case->type,
                    'source_system' => $case->source_system,
                ]
            );

            return $case;
        });
    }

    public function getOrCreateStandaloneArchiveCase(User $actor): RecoveryCase
    {
        return RecoveryCase::firstOrCreate(
            ['reference' => 'ARC-HISTORIQUE-PERMANENT'],
            [
                'type' => RecoveryCase::TYPE_MIGRATION,
                'title' => 'Archive historique permanente (lecture seule)',
                'source_system' => 'archive_directe',
                'timezone' => 'Africa/Douala',
                'services' => ['archive'],
                'status' => RecoveryCase::STATUS_RECONCILED,
                'created_by' => $actor->id,
            ]
        );
    }

    public function closeCase(RecoveryCase $case, User $actor, ?string $notes = null): RecoveryCase
    {
        return DB::transaction(function () use ($case, $actor, $notes): RecoveryCase {
            $locked = RecoveryCase::lockForUpdate()->findOrFail($case->id);

            $openConflicts = $locked->items()
                ->whereIn('status', [RecoveryItem::STATUS_CONFLICT, RecoveryItem::STATUS_DRAFT])
                ->count();

            if ($openConflicts > 0) {
                throw new InvalidArgumentException(
                    "Impossible de clôturer {$locked->reference} : {$openConflicts} pièce(s) restent en brouillon ou en conflit."
                );
            }

            $before = ['status' => $locked->status];
            $locked->update([
                'status' => RecoveryCase::STATUS_CLOSED,
                'closed_by' => $actor->id,
                'closed_at' => now(),
                'notes' => $notes ? trim(($locked->notes ? $locked->notes."\n" : '').$notes) : $locked->notes,
            ]);

            AuditLog::record(
                $actor->id,
                'reprise_action',
                "Clôture du dossier de reprise {$locked->reference}",
                'reprise',
                [
                    'recovery_case_id' => $locked->id,
                    'before' => $before,
                    'after' => ['status' => RecoveryCase::STATUS_CLOSED],
                ]
            );

            return $locked;
        });
    }

    public function addRegister(RecoveryCase $case, array $data, User $actor): RecoveryRegister
    {
        $service = $data['service'];
        if (! array_key_exists($service, RecoveryCase::SERVICES)) {
            throw new InvalidArgumentException("Service inconnu : {$service}");
        }

        $first = isset($data['expected_start_number']) && $data['expected_start_number'] !== '' ? (int) $data['expected_start_number'] : null;
        $last = isset($data['expected_end_number']) && $data['expected_end_number'] !== '' ? (int) $data['expected_end_number'] : null;
        if ($first !== null && $last !== null && $last < $first) {
            throw new InvalidArgumentException('Le dernier numéro du carnet doit être supérieur ou égal au premier.');
        }

        $register = RecoveryRegister::create([
            'recovery_case_id' => $case->id,
            'service' => $service,
            'point_of_sale_id' => $data['point_of_sale_id'] ?? null,
            'source_name' => trim((string) $data['source_name']),
            'series_code' => trim((string) ($data['series_code'] ?: strtoupper(substr($service, 0, 3)))),
            'expected_start_number' => $first,
            'expected_end_number' => $last,
            'expected_count' => $data['expected_count'] ?? (($first !== null && $last !== null) ? ($last - $first + 1) : null),
            'notes' => $data['notes'] ?? null,
            'created_by' => $actor->id,
        ]);

        AuditLog::record(
            $actor->id,
            'reprise_action',
            "Déclaration du carnet papier « {$register->source_name} » sur {$case->reference}",
            'reprise',
            [
                'recovery_register_id' => $register->id,
                'case' => $case->reference,
                'service' => $service,
                'source_name' => $register->source_name,
            ]
        );

        return $register;
    }

    public function storeAttachment(
        UploadedFile $file,
        User $actor,
        RecoveryCase $case,
        ?RecoveryItem $item = null,
        ?string $title = null,
    ): RecoveryAttachment {
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: 'bin');
        if (! in_array($ext, RecoveryAttachment::EXTENSIONS_AUTORISEES, true)) {
            throw new InvalidArgumentException("Format de justificatif refusé (.{$ext}).");
        }

        $folder = "reprise/dossiers/{$case->id}";
        $filename = Str::uuid().'.'.$ext;
        $path = $file->storeAs($folder, $filename, 'local');

        $attachment = RecoveryAttachment::create([
            'recovery_case_id' => $case->id,
            'recovery_item_id' => $item?->id,
            'title' => $title ? trim($title) : mb_substr($file->getClientOriginalName(), 0, 160),
            'disk' => 'local',
            'path' => $path,
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'mime_type' => $file->getClientMimeType(),
            'size_bytes' => (int) ($file->getSize() ?: 0),
            'uploaded_by' => $actor->id,
        ]);

        AuditLog::record(
            $actor->id,
            'reprise_action',
            "Dépôt du justificatif privé « {$attachment->original_name} »",
            'reprise',
            [
                'recovery_attachment_id' => $attachment->id,
                'original_name' => $attachment->original_name,
            ]
        );

        return $attachment;
    }

    public function deleteAttachment(RecoveryAttachment $attachment, User $actor): void
    {
        $snapshot = ['id' => $attachment->id, 'original_name' => $attachment->original_name];
        $attachment->delete();

        AuditLog::record(
            $actor->id,
            'reprise_action',
            "Mise à la corbeille du justificatif privé « {$snapshot['original_name']} »",
            'reprise',
            ['recovery_attachment_id' => $snapshot['id'], 'before' => $snapshot]
        );
    }

    public function upsertMapping(array $data, User $actor): RecoveryMapping
    {
        $type = $data['mapping_type'];
        if (! array_key_exists($type, RecoveryMapping::TYPES)) {
            throw new InvalidArgumentException("Type de correspondance inconnu : {$type}");
        }

        $mapping = RecoveryMapping::updateOrCreate(
            [
                'source_origin' => trim((string) $data['source_origin']),
                'mapping_type' => $type,
                'external_key' => trim((string) $data['external_key']),
            ],
            [
                'internal_id' => trim((string) $data['internal_id']),
                'internal_label' => isset($data['internal_label']) ? trim((string) $data['internal_label']) : null,
                'created_by' => $actor->id,
            ]
        );

        AuditLog::record(
            $actor->id,
            'reprise_action',
            "Correspondance enregistrée ({$mapping->mapping_type} : {$mapping->external_key})",
            'reprise',
            $mapping->only(['id', 'source_origin', 'mapping_type', 'external_key', 'internal_id', 'internal_label'])
        );

        return $mapping;
    }

    public function resolveRoom(string $sourceOrigin, ?string $roomRef): ?Room
    {
        if (! $roomRef) {
            return null;
        }
        $key = trim($roomRef);
        $map = RecoveryMapping::query()
            ->where('source_origin', $sourceOrigin)
            ->where('mapping_type', 'room')
            ->where('external_key', $key)
            ->first();

        if ($map) {
            if (is_numeric($map->internal_id) && ($r = Room::find((int) $map->internal_id))) {
                return $r;
            }
            if ($r = Room::where('number', $map->internal_id)->first()) {
                return $r;
            }
        }

        return Room::where('number', $key)->first();
    }

    public function resolveCustomer(string $sourceOrigin, ?string $externalRef, ?string $phone = null, ?string $email = null): ?Customer
    {
        if ($externalRef) {
            $map = RecoveryMapping::query()
                ->where('source_origin', $sourceOrigin)
                ->where('mapping_type', 'customer')
                ->where('external_key', trim($externalRef))
                ->first();
            if ($map && is_numeric($map->internal_id) && ($c = Customer::find((int) $map->internal_id))) {
                return $c;
            }
        }
        if ($email && ($c = Customer::where('email', trim($email))->first())) {
            return $c;
        }
        if ($phone && ($c = Customer::where('phone', trim($phone))->first())) {
            return $c;
        }

        return null;
    }

    public function resolveSupplier(string $sourceOrigin, ?string $supplierRef): ?Supplier
    {
        if (! $supplierRef) {
            return null;
        }
        $key = trim($supplierRef);
        $map = RecoveryMapping::query()
            ->where('source_origin', $sourceOrigin)
            ->where('mapping_type', 'supplier')
            ->where('external_key', $key)
            ->first();
        if ($map) {
            if (is_numeric($map->internal_id) && ($s = Supplier::find((int) $map->internal_id))) {
                return $s;
            }
            if ($s = Supplier::where('code', $map->internal_id)->first()) {
                return $s;
            }
        }

        return Supplier::where('code', $key)->orWhere('name', $key)->first();
    }

    public function resolveStockItem(string $sourceOrigin, ?string $itemRef): ?StockItem
    {
        if (! $itemRef) {
            return null;
        }
        $key = trim($itemRef);
        $map = RecoveryMapping::query()
            ->where('source_origin', $sourceOrigin)
            ->where('mapping_type', 'stock_item')
            ->where('external_key', $key)
            ->first();
        if ($map) {
            if (is_numeric($map->internal_id) && ($s = StockItem::find((int) $map->internal_id))) {
                return $s;
            }
            if ($s = StockItem::where('reference', $map->internal_id)->first()) {
                return $s;
            }
        }

        return StockItem::where('reference', $key)->orWhere('name', $key)->first();
    }

    public function resolveShopProduct(string $sourceOrigin, ?string $productRef): ?ShopProduct
    {
        if (! $productRef) {
            return null;
        }
        $key = trim($productRef);
        $map = RecoveryMapping::query()
            ->where('source_origin', $sourceOrigin)
            ->where('mapping_type', 'shop_product')
            ->where('external_key', $key)
            ->first();
        if ($map) {
            if (is_numeric($map->internal_id) && ($p = ShopProduct::find((int) $map->internal_id))) {
                return $p;
            }
            if ($p = ShopProduct::where('sku', $map->internal_id)->first()) {
                return $p;
            }
        }

        return ShopProduct::where('sku', $key)->orWhere('name', $key)->first();
    }

    public function resolveAccount(string $sourceOrigin, ?string $accountCode): ?Account
    {
        if (! $accountCode) {
            return null;
        }
        $key = trim($accountCode);
        $map = RecoveryMapping::query()
            ->where('source_origin', $sourceOrigin)
            ->where('mapping_type', 'account')
            ->where('external_key', $key)
            ->first();

        $code = $map?->internal_id ?: $key;

        return Account::where('code', $code)->first();
    }

    /** @return array<string, int> */
    private function normalizeReferenceTotals(array $totals): array
    {
        $clean = [];
        foreach (array_keys(RecoveryCase::SERVICES) as $service) {
            if (isset($totals[$service]) && $totals[$service] !== '' && $totals[$service] !== null) {
                $clean[$service] = max(0, (int) round(((float) $totals[$service]) * 100));
            }
        }

        return $clean;
    }
}
