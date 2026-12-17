<?php

namespace App\Notifications;

use App\Models\StockItem;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Un article vient de franchir son SA, d'entamer son SS ou d'arriver en rupture.
 * Destinée à l'économe et au responsable des achats : c'est le moment de
 * lancer un réapprovisionnement, avant la rupture qui bloquerait un
 * département.
 */
class StockItemBelowThreshold extends Notification
{
    use Queueable;

    public const STAGE_ALERT = 'alert';

    public const STAGE_SAFETY = 'safety';

    public function __construct(public StockItem $item, public string $stage = self::STAGE_ALERT) {}

    public function via(object $notifiable): array
    {
        return ['database', 'webpush'];
    }

    /** La fiche de l'article pour qui tient le magasin, les propositions de réapprovisionnement pour l'acheteur. */
    private function url(object $notifiable): string
    {
        $droits = app(\App\Services\PermissionResolver::class);

        // L'acheteur réapprovisionne ; l'économat surveille le stock de l'article.
        if ($notifiable instanceof \App\Models\User && $droits->allows($notifiable, 'economat.control.suggestions.voir')
            && ($notifiable->exerce(['purchasing_manager']) || ! $droits->allows($notifiable, 'economat.items.voir'))) {
            return route('economat.control.suggestions.index');
        }

        return route('economat.items.show', $this->item);
    }

    private function quantity(float $value): string
    {
        return rtrim(rtrim(number_format($value, 3, ',', ' '), '0'), ',');
    }

    private function detail(): string
    {
        $stock = (float) $this->item->current_stock;

        if ($this->stage === self::STAGE_SAFETY) {
            return "{$this->item->name} : le stock de sécurité est entamé. Il reste "
                . "{$this->quantity($stock)} {$this->item->unit} (SS : "
                . "{$this->quantity((float) $this->item->safety_stock)}).";
        }

        if ($stock <= 0) {
            return "{$this->item->name} est en rupture de stock.";
        }

        return "{$this->item->name} : il reste {$this->quantity($stock)} {$this->item->unit}"
            . " (SA : {$this->quantity($this->item->alertStockLevel())}).";
    }

    private function title(): string
    {
        if ($this->stage === self::STAGE_SAFETY) {
            return 'Stock de sécurité entamé';
        }

        return (float) $this->item->current_stock <= 0 ? 'Rupture de stock' : 'Stock bas';
    }

    public function toArray(object $notifiable): array
    {
        return [
            'stock_item_id' => $this->item->id,
            'title'   => $this->title(),
            'message' => $this->detail(),
            'url'     => $this->url($notifiable),
        ];
    }

    public function toWebPush(object $notifiable): array
    {
        return [
            'title' => $this->title(),
            'body'  => $this->detail(),
            'url'   => $this->url($notifiable),
            // Un tag par article : les alertes successives sur le même article
            // se remplacent au lieu de s'accumuler.
            'tag'   => $this->stage === self::STAGE_SAFETY
                ? 'stock-safety-' . $this->item->id
                : 'stock-low-' . $this->item->id,
        ];
    }
}
