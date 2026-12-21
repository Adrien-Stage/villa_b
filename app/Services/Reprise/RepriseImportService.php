<?php

namespace App\Services\Reprise;

use App\Models\Booking;
use App\Models\GoodsReceipt;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PurchaseOrder;
use App\Models\RecoveryCase;
use App\Models\RecoveryItem;
use App\Models\RecoveryMapping;
use App\Models\RestaurantCustomerOrder;
use App\Models\ShopOrder;
use App\Models\SupplierInvoice;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Csv;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Import guidé CSV / XLSX et détection stricte des doublons & collisions
 * avant toute écriture dans les tables métier.
 */
class RepriseImportService
{
    public const TEMPLATES = [
        RecoveryItem::DOC_OPEN_STAY => [
            'service' => 'hebergement',
            'columns' => [
                'external_reference', 'business_date', 'room_number', 'customer_first_name', 'customer_last_name',
                'customer_phone', 'customer_email', 'check_in', 'check_out', 'price_per_night_fcfa',
                'extras_fcfa', 'deposit_paid_fcfa', 'paper_author_name', 'notes',
            ],
            'sample' => [
                'STAY-MIG-001', '2026-12-01', '101', 'Amina', 'Ndiaye',
                '+237690000001', 'amina@example.test', '2026-11-30', '2026-12-03', '40000',
                '0', '40000', 'Chef Réception', 'Séjour en cours à la bascule',
            ],
        ],
        RecoveryItem::DOC_FUTURE_BOOKING => [
            'service' => 'hebergement',
            'columns' => [
                'external_reference', 'business_date', 'room_number', 'customer_first_name', 'customer_last_name',
                'customer_phone', 'check_in', 'check_out', 'price_per_night_fcfa', 'deposit_paid_fcfa',
                'source', 'paper_author_name', 'notes',
            ],
            'sample' => [
                'RES-MIG-001', '2026-12-02', '102', 'Paul', 'Mballa',
                '+237690000002', '2026-12-10', '2026-12-12', '45000', '20000',
                'direct', 'Réception', 'Réservation confirmée avant bascule',
            ],
        ],
        RecoveryItem::DOC_STAY_PAYMENT => [
            'service' => 'hebergement',
            'columns' => [
                'external_reference', 'business_date', 'real_occurred_at', 'booking_number', 'amount_fcfa',
                'payment_method', 'cash_handling', 'paper_author_name', 'notes',
            ],
            'sample' => [
                'REC-PAIE-001', '2026-12-01', '2026-12-01 15:20', 'BK-2026-0001', '25000',
                'cash', 'already_in_drawer', 'Réception Matin', 'Encaissement pendant coupure',
            ],
        ],
        RecoveryItem::DOC_RESTAURANT_TICKET => [
            'service' => 'restaurant',
            'columns' => [
                'external_reference', 'business_date', 'real_occurred_at', 'table_number', 'customer_name',
                'items_summary', 'amount_fcfa', 'payment_status', 'payment_method', 'cash_handling',
                'booking_number', 'paper_author_name', 'notes',
            ],
            'sample' => [
                'TKT-RES-042', '2026-12-01', '2026-12-01 20:15', 'T04', 'Client Table 4',
                '2x Ndolé Royal; 2x Jus Foléré', '18000', 'paid', 'cash', 'already_in_drawer',
                '', 'Caissier Soir', 'Ticket papier pendant panne réseau',
            ],
        ],
        RecoveryItem::DOC_SHOP_SALE => [
            'service' => 'boutique',
            'columns' => [
                'external_reference', 'business_date', 'real_occurred_at', 'product_sku_or_name', 'quantity',
                'unit_price_fcfa', 'payment_status', 'payment_method', 'cash_handling', 'booking_number',
                'paper_author_name', 'notes',
            ],
            'sample' => [
                'VTE-BTQ-012', '2026-12-01', '2026-12-01 16:40', 'ART-BTQ-01', '2',
                '5000', 'paid', 'cash', 'already_in_drawer', '',
                'Vendeuse Boutique', 'Vente manuelle pendant coupure',
            ],
        ],
        RecoveryItem::DOC_OPENING_STOCK => [
            'service' => 'economat',
            'columns' => [
                'external_reference', 'business_date', 'stock_item_ref_or_name', 'quantity',
                'unit_cost_fcfa', 'paper_author_name', 'notes',
            ],
            'sample' => [
                'STK-INIT-001', '2026-12-01', 'RIZ-25KG', '12',
                '14500', 'Chef Économe', 'Stock initial inventaire de bascule',
            ],
        ],
        RecoveryItem::DOC_STOCK_MOVEMENT => [
            'service' => 'economat',
            'columns' => [
                'external_reference', 'business_date', 'real_occurred_at', 'direction', 'stock_item_ref_or_name',
                'quantity', 'unit_cost_fcfa', 'reason', 'paper_author_name',
            ],
            'sample' => [
                'MVT-ECO-019', '2026-12-01', '2026-12-01 11:00', 'out', 'RIZ-25KG',
                '3', '14500', 'Sortie cuisine pendant panne', 'Magasinier',
            ],
        ],
        RecoveryItem::DOC_PARTIAL_PO => [
            'service' => 'achats',
            'columns' => [
                'external_reference', 'business_date', 'supplier_ref_or_name', 'stock_item_ref_or_name',
                'quantity_ordered', 'quantity_received', 'unit_price_fcfa', 'paper_author_name', 'notes',
            ],
            'sample' => [
                'BC-MIG-007', '2026-11-28', 'SUP-BRASSERIE', 'EAU-PACK',
                '50', '30', '3000', 'Resp. Achats', 'Reliquat de 20 packs à livrer',
            ],
        ],
        RecoveryItem::DOC_SUPPLIER_DEBT => [
            'service' => 'comptabilite',
            'columns' => [
                'external_reference', 'business_date', 'due_date', 'supplier_ref_or_name',
                'charge_account', 'label', 'amount_ttc_fcfa', 'post_to_ledger', 'paper_author_name',
            ],
            'sample' => [
                'FFR-MIG-003', '2026-11-25', '2026-12-25', 'SUP-BRASSERIE',
                '601000', 'Facture fournisseur reprise à solder', '150000', '0', 'Comptable',
            ],
        ],
        RecoveryItem::DOC_CLIENT_INVOICE => [
            'service' => 'comptabilite',
            'columns' => [
                'external_reference', 'business_date', 'customer_phone_or_email', 'customer_first_name',
                'customer_last_name', 'total_fcfa', 'paid_fcfa', 'paper_author_name', 'notes',
            ],
            'sample' => [
                'FAC-MIG-009', '2026-11-20', '+237690000009', 'Société', 'Alpha',
                '200000', '50000', 'Comptable', 'Facture séminaire ouverte avant bascule',
            ],
        ],
        RecoveryItem::DOC_CUTOVER_BALANCE => [
            'service' => 'comptabilite',
            'columns' => [
                'external_reference', 'business_date', 'account_code', 'debit_fcfa', 'credit_fcfa',
                'auxiliary_type', 'auxiliary_ref', 'label', 'paper_author_name',
            ],
            'sample' => [
                'ANOV-2026-01', '2026-12-01', '521000', '1250000', '0',
                '', '', 'Solde banque à la bascule', 'Responsable Financier',
            ],
        ],
        RecoveryItem::DOC_HOUSEKEEPING_TASK => [
            'service' => 'housekeeping',
            'columns' => [
                'external_reference', 'business_date', 'real_occurred_at', 'room_number', 'kind',
                'action', 'paper_author_name', 'notes',
            ],
            'sample' => [
                'HK-PAN-014', '2026-12-01', '2026-12-01 13:15', '104', 'depart',
                'cleaned', 'Gouvernante', 'Chambre nettoyée pendant coupure',
            ],
        ],
        RecoveryItem::DOC_HISTORICAL_ARCHIVE => [
            'service' => 'archive',
            'columns' => [
                'external_reference', 'archive_type', 'business_date', 'third_party_name', 'service',
                'amount_fcfa', 'title', 'summary',
            ],
            'sample' => [
                'ARC-2025-118', 'facture_close', '2025-11-18', 'Client Historique SA', 'hebergement',
                '320000', 'Facture ancienne 2025-118', 'Archive historique consultable uniquement',
            ],
        ],
    ];

    public function buildTemplateFile(string $documentType, string $format = 'csv'): array
    {
        $def = self::TEMPLATES[$documentType] ?? null;
        if (! $def) {
            throw new InvalidArgumentException("Aucun gabarit défini pour « {$documentType} ».");
        }

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        foreach ($def['columns'] as $colIndex => $colName) {
            $cell = Coordinate::stringFromColumnIndex($colIndex + 1).'1';
            $sheet->setCellValue($cell, $colName);
            $valCell = Coordinate::stringFromColumnIndex($colIndex + 1).'2';
            $sheet->setCellValue($valCell, (string) ($def['sample'][$colIndex] ?? ''));
        }

        $tmp = tempnam(sys_get_temp_dir(), 'reprise_tpl_');
        if ($format === 'xlsx') {
            $writer = new Xlsx($spreadsheet);
            $writer->save($tmp);
            $mime = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
            $ext = 'xlsx';
        } else {
            $writer = new Csv($spreadsheet);
            $writer->setDelimiter(';');
            $writer->setUseBOM(true);
            $writer->save($tmp);
            $mime = 'text/csv; charset=UTF-8';
            $ext = 'csv';
        }

        $content = (string) file_get_contents($tmp);
        @unlink($tmp);

        return [
            'content' => $content,
            'mime' => $mime,
            'filename' => "modele-reprise-{$documentType}.{$ext}",
        ];
    }

    /**
     * Analyse un fichier CSV ou XLSX sans rien écrire dans l'exploitation.
     *
     * @return array{rows: array<int, array<string, mixed>>, summary: array<string, int>}
     */
    public function analyzeUploadedFile(UploadedFile $file, RecoveryCase $case, string $documentType): array
    {
        if (! array_key_exists($documentType, RecoveryItem::DOCUMENT_TYPES)) {
            throw new InvalidArgumentException("Type de pièce inconnu : {$documentType}");
        }

        $spreadsheet = IOFactory::load($file->getRealPath());
        $raw = $spreadsheet->getActiveSheet()->toArray(null, true, true, false);
        if (count($raw) < 2) {
            throw new InvalidArgumentException('Le fichier est vide ou ne contient que la ligne d’en-tête.');
        }

        $aliases = RecoveryMapping::query()
            ->where('source_origin', $case->source_system)
            ->where('mapping_type', 'column_alias')
            ->pluck('internal_id', 'external_key')
            ->all();

        $headers = array_map(
            fn ($h): string => $this->normalizeHeader((string) $h, $aliases),
            array_shift($raw)
        );

        $rows = [];
        $seenInFile = [];
        $summary = ['total' => 0, 'ready' => 0, 'duplicate_same_hash' => 0, 'conflict' => 0, 'already_exists' => 0];

        foreach ($raw as $index => $line) {
            $assoc = [];
            $nonEmpty = false;
            foreach ($headers as $i => $key) {
                if ($key === '') {
                    continue;
                }
                $val = isset($line[$i]) ? trim((string) $line[$i]) : '';
                if ($val !== '') {
                    $nonEmpty = true;
                }
                $assoc[$key] = $val;
            }
            if (! $nonEmpty) {
                continue;
            }

            $summary['total']++;
            $normalized = $this->normalizeRow($case, $documentType, $assoc, $index + 2);
            $ref = $normalized['external_reference'];

            if (isset($seenInFile[$ref])) {
                $status = $seenInFile[$ref] === $normalized['content_hash'] ? 'duplicate_same_hash' : 'conflict';
                $normalized['analysis_status'] = $status;
                $normalized['analysis_note'] = 'Doublon dans le même fichier';
                $summary[$status]++;
                $rows[] = $normalized;

                continue;
            }
            $seenInFile[$ref] = $normalized['content_hash'];

            $existingItem = RecoveryItem::query()
                ->where('source_origin', $case->source_system)
                ->where('document_type', $documentType)
                ->where('external_reference', $ref)
                ->first();

            if ($existingItem) {
                if ($existingItem->content_hash === $normalized['content_hash']) {
                    $normalized['analysis_status'] = 'duplicate_same_hash';
                    $normalized['analysis_note'] = "Déjà reprise à l'identique (pièce #{$existingItem->id})";
                    $summary['duplicate_same_hash']++;
                } else {
                    $normalized['analysis_status'] = 'conflict';
                    $normalized['analysis_note'] = "Même référence qu'une pièce existante (#{$existingItem->id}) mais contenu modifié";
                    $summary['conflict']++;
                }
                $rows[] = $normalized;

                continue;
            }

            if ($match = $this->findOperationalCollision($documentType, $ref)) {
                $normalized['analysis_status'] = 'already_exists';
                $normalized['analysis_note'] = $match['label'];
                $normalized['matched_model_type'] = $match['type'];
                $normalized['matched_model_id'] = $match['id'];
                $summary['already_exists']++;
                $rows[] = $normalized;

                continue;
            }

            $normalized['analysis_status'] = 'ready';
            $normalized['analysis_note'] = 'Prêt à enregistrer en brouillon';
            $summary['ready']++;
            $rows[] = $normalized;
        }

        return ['rows' => $rows, 'summary' => $summary];
    }

    /** @param array<int, array<string, mixed>> $rows */
    public function commitAnalyzedRows(RecoveryCase $case, array $rows, User $actor, ?int $registerId = null): array
    {
        $created = 0;
        $conflicts = 0;
        $skipped = 0;

        DB::transaction(function () use ($case, $rows, $actor, $registerId, &$created, &$conflicts, &$skipped): void {
            foreach ($rows as $row) {
                $analysisStatus = $row['analysis_status'] ?? 'ready';
                if ($analysisStatus === 'duplicate_same_hash') {
                    $skipped++;

                    continue;
                }

                $status = match ($analysisStatus) {
                    'conflict' => RecoveryItem::STATUS_CONFLICT,
                    'already_exists' => RecoveryItem::STATUS_MATCHED_EXISTING,
                    default => RecoveryItem::STATUS_DRAFT,
                };

                $existing = RecoveryItem::query()
                    ->where('source_origin', $case->source_system)
                    ->where('document_type', $row['document_type'])
                    ->where('external_reference', $row['external_reference'])
                    ->first();

                if ($existing) {
                    if (! in_array($existing->status, [RecoveryItem::STATUS_APPLIED, RecoveryItem::STATUS_ARCHIVED], true)) {
                        $existing->update([
                            'status' => RecoveryItem::STATUS_CONFLICT,
                            'validation_errors' => [$row['analysis_note'] ?? 'Conflit détecté lors d’un nouvel import.'],
                            'preview_impact' => array_merge($existing->preview_impact ?? [], [
                                'incoming_conflict' => [
                                    'content_hash' => $row['content_hash'],
                                    'amount_cents' => (int) ($row['amount_cents'] ?? 0),
                                    'payload' => $row['payload'],
                                ],
                            ]),
                            'validated_by' => null,
                            'validated_at' => null,
                        ]);
                        $conflicts++;

                        continue;
                    }

                    $row['external_reference'] = mb_substr($row['external_reference'], 0, 95)
                        .'#CONFLICT-'.substr($row['content_hash'], 0, 6);
                }

                RecoveryItem::create([
                    'recovery_case_id' => $case->id,
                    'recovery_register_id' => $registerId,
                    'service' => $row['service'],
                    'document_type' => $row['document_type'],
                    'source_origin' => $case->source_system,
                    'external_reference' => $row['external_reference'],
                    'content_hash' => $row['content_hash'],
                    'real_occurred_at' => $row['real_occurred_at'],
                    'business_date' => $row['business_date'],
                    'amount_cents' => (int) ($row['amount_cents'] ?? 0),
                    'deposit_cents' => (int) ($row['deposit_cents'] ?? 0),
                    'cash_handling' => $row['cash_handling'] ?: RecoveryItem::CASH_NONE,
                    'status' => $status,
                    'payload' => $row['payload'],
                    'validation_errors' => $status !== RecoveryItem::STATUS_DRAFT ? [$row['analysis_note']] : null,
                    'matched_model_type' => $row['matched_model_type'] ?? null,
                    'matched_model_id' => $row['matched_model_id'] ?? null,
                    'paper_author_name' => $row['paper_author_name'] ?? null,
                    'entered_by' => $actor->id,
                ]);

                if ($status === RecoveryItem::STATUS_DRAFT) {
                    $created++;
                } else {
                    $conflicts++;
                }
            }

            if ($case->status === RecoveryCase::STATUS_DRAFT && ($created > 0 || $conflicts > 0)) {
                $case->update(['status' => RecoveryCase::STATUS_IN_PROGRESS]);
            }
        });

        return ['created' => $created, 'conflicts' => $conflicts, 'skipped' => $skipped];
    }

    public function buildManualItem(RecoveryCase $case, array $input, User $actor): RecoveryItem
    {
        $documentType = $input['document_type'];
        if (! array_key_exists($documentType, RecoveryItem::DOCUMENT_TYPES)) {
            throw new InvalidArgumentException("Type de pièce inconnu : {$documentType}");
        }

        $service = $this->defaultServiceFor($documentType, $input['service'] ?? null);
        $externalRef = trim((string) $input['external_reference']);
        $payload = is_array($input['payload'] ?? null) ? $input['payload'] : [];
        $amountCents = $this->parseFcfaToCents($input['amount_fcfa'] ?? ($payload['amount_fcfa'] ?? 0));
        $depositCents = $this->parseFcfaToCents($input['deposit_fcfa'] ?? ($payload['deposit_paid_fcfa'] ?? 0));
        $businessDate = $input['business_date'] ?? now()->toDateString();
        $occurredAt = ! empty($input['real_occurred_at']) ? $input['real_occurred_at'] : ($businessDate.' 12:00:00');
        $hash = RecoveryItem::computeHash($documentType, $externalRef, $payload);

        $existing = RecoveryItem::query()
            ->where('source_origin', $case->source_system)
            ->where('document_type', $documentType)
            ->where('external_reference', $externalRef)
            ->first();

        if ($existing && $existing->content_hash === $hash) {
            throw new InvalidArgumentException("Cette pièce ({$externalRef}) a déjà été saisie à l'identique.");
        }

        $match = $existing
            ? ['label' => "Collision avec la pièce #{$existing->id} (contenu différent).", 'type' => RecoveryItem::class, 'id' => $existing->id]
            : $this->findOperationalCollision($documentType, $externalRef);

        $status = $existing
            ? RecoveryItem::STATUS_CONFLICT
            : ($match ? RecoveryItem::STATUS_MATCHED_EXISTING : RecoveryItem::STATUS_DRAFT);

        $item = RecoveryItem::create([
            'recovery_case_id' => $case->id,
            'recovery_register_id' => ! empty($input['recovery_register_id']) ? (int) $input['recovery_register_id'] : null,
            'service' => $service,
            'document_type' => $documentType,
            'source_origin' => $case->source_system,
            'external_reference' => $externalRef,
            'content_hash' => $hash,
            'real_occurred_at' => $occurredAt,
            'business_date' => $businessDate,
            'amount_cents' => $amountCents,
            'deposit_cents' => $depositCents,
            'cash_handling' => ! empty($input['cash_handling']) ? $input['cash_handling'] : RecoveryItem::CASH_NONE,
            'status' => $status,
            'payload' => $payload,
            'validation_errors' => $match ? [$match['label']] : null,
            'matched_model_type' => $match['type'] ?? null,
            'matched_model_id' => $match['id'] ?? null,
            'paper_author_name' => $input['paper_author_name'] ?? null,
            'entered_by' => $actor->id,
        ]);

        if ($case->status === RecoveryCase::STATUS_DRAFT) {
            $case->update(['status' => RecoveryCase::STATUS_IN_PROGRESS]);
        }

        return $item;
    }

    /** @param array<string, string> $aliases */
    private function normalizeHeader(string $raw, array $aliases): string
    {
        $clean = strtolower(trim($raw));
        $clean = str_replace([' ', '-', '/', 'é', 'è', 'ê', 'à', 'ô', 'ç'], ['_', '_', '_', 'e', 'e', 'e', 'a', 'o', 'c'], $clean);
        $clean = preg_replace('/[^a-z0-9_]/', '', $clean) ?: '';

        if (isset($aliases[$clean])) {
            return (string) $aliases[$clean];
        }

        $builtIn = [
            'ref' => 'external_reference',
            'reference' => 'external_reference',
            'numero' => 'external_reference',
            'date' => 'business_date',
            'date_metier' => 'business_date',
            'chambre' => 'room_number',
            'montant' => 'amount_fcfa',
            'montant_fcfa' => 'amount_fcfa',
            'acompte' => 'deposit_paid_fcfa',
            'auteur_papier' => 'paper_author_name',
        ];

        return $builtIn[$clean] ?? $clean;
    }

    private function normalizeRow(RecoveryCase $case, string $documentType, array $assoc, int $rowNumber): array
    {
        $ref = trim((string) ($assoc['external_reference'] ?? ("ROW-{$rowNumber}")));
        $businessDate = ! empty($assoc['business_date']) ? substr((string) $assoc['business_date'], 0, 10) : now()->toDateString();
        $occurredAt = ! empty($assoc['real_occurred_at']) ? $assoc['real_occurred_at'] : ($businessDate.' 12:00:00');
        $service = $this->defaultServiceFor($documentType, $assoc['service'] ?? null);
        $depositCents = $this->parseFcfaToCents($assoc['deposit_paid_fcfa'] ?? 0);

        $amountCents = match ($documentType) {
            RecoveryItem::DOC_OPEN_STAY => $this->computeStayAmountCents($assoc),
            RecoveryItem::DOC_FUTURE_BOOKING => $this->computeStayAmountCents($assoc) ?: $depositCents,
            RecoveryItem::DOC_SHOP_SALE => $this->parseFcfaToCents($assoc['unit_price_fcfa'] ?? 0) * max(1, (int) ($assoc['quantity'] ?? 1)),
            RecoveryItem::DOC_OPENING_STOCK, RecoveryItem::DOC_STOCK_MOVEMENT => (int) round(((float) ($assoc['quantity'] ?? 0)) * $this->parseFcfaToCents($assoc['unit_cost_fcfa'] ?? 0)),
            RecoveryItem::DOC_PARTIAL_PO => (int) round(max(0, ((float) ($assoc['quantity_ordered'] ?? 0)) - ((float) ($assoc['quantity_received'] ?? 0))) * $this->parseFcfaToCents($assoc['unit_price_fcfa'] ?? 0)),
            RecoveryItem::DOC_SUPPLIER_DEBT => $this->parseFcfaToCents($assoc['amount_ttc_fcfa'] ?? 0),
            RecoveryItem::DOC_CLIENT_INVOICE => $this->parseFcfaToCents($assoc['total_fcfa'] ?? 0),
            RecoveryItem::DOC_CUTOVER_BALANCE => $this->parseFcfaToCents($assoc['debit_fcfa'] ?? 0) + $this->parseFcfaToCents($assoc['credit_fcfa'] ?? 0),
            default => $this->parseFcfaToCents($assoc['amount_fcfa'] ?? 0),
        };

        return [
            'row_number' => $rowNumber,
            'service' => $service,
            'document_type' => $documentType,
            'external_reference' => $ref,
            'business_date' => $businessDate,
            'real_occurred_at' => $occurredAt,
            'amount_cents' => $amountCents,
            'deposit_cents' => $depositCents,
            'cash_handling' => ! empty($assoc['cash_handling']) ? $assoc['cash_handling'] : RecoveryItem::CASH_NONE,
            'paper_author_name' => $assoc['paper_author_name'] ?? null ?: null,
            'payload' => $assoc,
            'content_hash' => RecoveryItem::computeHash($documentType, $ref, $assoc),
        ];
    }

    private function computeStayAmountCents(array $assoc): int
    {
        $nights = 1;
        if (! empty($assoc['check_in']) && ! empty($assoc['check_out'])) {
            try {
                $in = Carbon::parse($assoc['check_in']);
                $out = Carbon::parse($assoc['check_out']);
                $nights = max(1, (int) $in->diffInDays($out));
            } catch (\Throwable) {
                $nights = 1;
            }
        }
        $rateCents = $this->parseFcfaToCents($assoc['price_per_night_fcfa'] ?? 0);
        $extrasCents = $this->parseFcfaToCents($assoc['extras_fcfa'] ?? 0);

        return ($nights * $rateCents) + $extrasCents;
    }

    private function parseFcfaToCents(mixed $value): int
    {
        if (is_int($value)) {
            return $value * 100;
        }
        $clean = str_replace([' ', "\u{00A0}", ','], ['', '', '.'], trim((string) $value));
        if ($clean === '' || ! is_numeric($clean)) {
            return 0;
        }

        return (int) round(((float) $clean) * 100);
    }

    private function defaultServiceFor(string $documentType, ?string $override = null): string
    {
        if ($override && array_key_exists($override, RecoveryCase::SERVICES)) {
            return $override;
        }

        return match ($documentType) {
            RecoveryItem::DOC_FUTURE_BOOKING,
            RecoveryItem::DOC_OPEN_STAY,
            RecoveryItem::DOC_STAY_CHECKIN,
            RecoveryItem::DOC_STAY_CHECKOUT,
            RecoveryItem::DOC_STAY_PAYMENT => 'hebergement',
            RecoveryItem::DOC_RESTAURANT_TICKET => 'restaurant',
            RecoveryItem::DOC_SHOP_SALE => 'boutique',
            RecoveryItem::DOC_OPENING_STOCK,
            RecoveryItem::DOC_STOCK_MOVEMENT,
            RecoveryItem::DOC_GOODS_RECEIPT => 'economat',
            RecoveryItem::DOC_PARTIAL_PO => 'achats',
            RecoveryItem::DOC_HOUSEKEEPING_TASK => 'housekeeping',
            RecoveryItem::DOC_HISTORICAL_ARCHIVE => 'archive',
            default => 'comptabilite',
        };
    }

    /** @return ?array{label: string, type: string, id: int} */
    private function findOperationalCollision(string $documentType, string $externalRef): ?array
    {
        return match ($documentType) {
            RecoveryItem::DOC_FUTURE_BOOKING,
            RecoveryItem::DOC_OPEN_STAY => ($b = Booking::where('booking_number', $externalRef)->first())
                ? ['label' => "Réservation/séjour {$b->booking_number} déjà présent en base (#{$b->id}).", 'type' => Booking::class, 'id' => $b->id]
                : null,
            RecoveryItem::DOC_STAY_PAYMENT => ($p = Payment::where('external_reference', $externalRef)->orWhere('reference', $externalRef)->first())
                ? ['label' => "Paiement {$externalRef} déjà enregistré (#{$p->id}).", 'type' => Payment::class, 'id' => $p->id]
                : null,
            RecoveryItem::DOC_RESTAURANT_TICKET => ($o = RestaurantCustomerOrder::where('notes', 'like', "%Reprise {$externalRef}%")->first())
                ? ['label' => "Commande restaurant déjà enregistrée pour {$externalRef} (#{$o->id}).", 'type' => RestaurantCustomerOrder::class, 'id' => $o->id]
                : null,
            RecoveryItem::DOC_SHOP_SALE => ($s = ShopOrder::where('order_number', $externalRef)->first())
                ? ['label' => "Vente boutique {$s->order_number} déjà enregistrée (#{$s->id}).", 'type' => ShopOrder::class, 'id' => $s->id]
                : null,
            RecoveryItem::DOC_GOODS_RECEIPT => ($r = GoodsReceipt::where('number', $externalRef)->first())
                ? ['label' => "Bon de réception {$r->number} déjà enregistré (#{$r->id}).", 'type' => GoodsReceipt::class, 'id' => $r->id]
                : null,
            RecoveryItem::DOC_PARTIAL_PO => ($po = PurchaseOrder::where('number', $externalRef)->first())
                ? ['label' => "Bon de commande {$po->number} déjà enregistré (#{$po->id}).", 'type' => PurchaseOrder::class, 'id' => $po->id]
                : null,
            RecoveryItem::DOC_CLIENT_INVOICE => ($inv = Invoice::where('invoice_number', $externalRef)->first())
                ? ['label' => "Facture client {$inv->invoice_number} déjà enregistrée (#{$inv->id}).", 'type' => Invoice::class, 'id' => $inv->id]
                : null,
            RecoveryItem::DOC_SUPPLIER_DEBT => ($si = SupplierInvoice::where('number', $externalRef)->first())
                ? ['label' => "Facture fournisseur {$si->number} déjà enregistrée (#{$si->id}).", 'type' => SupplierInvoice::class, 'id' => $si->id]
                : null,
            default => null,
        };
    }
}
