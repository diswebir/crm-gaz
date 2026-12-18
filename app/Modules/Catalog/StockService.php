<?php
declare(strict_types=1);

namespace App\Modules\Catalog;

use App\Core\Database;
use App\Support\Audit;
use App\Support\Clock;
use PDO;
use RuntimeException;

final class InsufficientStockException extends RuntimeException
{
    public function __construct(public readonly string $productName, public readonly int $available, public readonly int $requested)
    {
        parent::__construct(sprintf('موجودی «%s» کافی نیست (موجود: %d، درخواست: %d)', $productName, $available, $requested));
    }
}

final class StockService
{
    /**
     * Atomically deduct stock for a list of items. MUST be called inside Database::tx().
     * @param array<int,int> $items product_id => qty
     */
    public static function deductItems(PDO $pdo, array $items, string $reference): void
    {
        foreach ($items as $productId => $qty) {
            $productId = (int)$productId;
            $qty = (int)$qty;
            if ($qty <= 0) {
                continue;
            }
            $st = $pdo->prepare('SELECT id, name, stock FROM products WHERE id = ? FOR UPDATE');
            $st->execute([$productId]);
            $row = $st->fetch();
            if ($row === false) {
                throw new RuntimeException('محصول انتخاب‌شده یافت نشد.');
            }
            if ((int)$row['stock'] < $qty) {
                throw new InsufficientStockException((string)$row['name'], (int)$row['stock'], $qty);
            }
            $pdo->prepare('UPDATE products SET stock = stock - ?, updated_at = ? WHERE id = ?')
                ->execute([$qty, Clock::nowUtcString(), $productId]);
            $pdo->prepare('INSERT INTO stock_movements (product_id, qty, type, reference_type, reference_id, created_by, created_at) VALUES (?, ?, \'sale\', \'invoice\', ?, ?, ?)')
                ->execute([$productId, -$qty, $reference, \App\Core\Auth::id(), Clock::nowUtcString()]);
        }
    }

    /** Restock products when an invoice is cancelled. MUST be called inside Database::tx(). */
    public static function restockInvoice(PDO $pdo, int $invoiceId, string $reference): void
    {
        $items = Database::all('SELECT product_id, SUM(qty) AS qty FROM invoice_items WHERE invoice_id = ? AND product_id IS NOT NULL GROUP BY product_id', [$invoiceId]);
        foreach ($items as $item) {
            $qty = (int)$item['qty'];
            $productId = (int)$item['product_id'];
            $pdo->prepare('UPDATE products SET stock = stock + ?, updated_at = ? WHERE id = ?')
                ->execute([$qty, Clock::nowUtcString(), $productId]);
            $pdo->prepare('INSERT INTO stock_movements (product_id, qty, type, reference_type, reference_id, created_by, created_at) VALUES (?, ?, \'cancel_restock\', \'invoice\', ?, ?, ?)')
                ->execute([$productId, $qty, $reference, \App\Core\Auth::id(), Clock::nowUtcString()]);
        }
    }

    /** Manual inbound stock adjustment from the products UI. */
    public static function stockIn(int $productId, int $qty, string $note): void
    {
        Database::tx(static function (PDO $pdo) use ($productId, $qty, $note): void {
            $st = $pdo->prepare('SELECT id FROM products WHERE id = ? FOR UPDATE');
            $st->execute([$productId]);
            if ($st->fetch() === false) {
                throw new RuntimeException('محصول یافت نشد.');
            }
            $pdo->prepare('UPDATE products SET stock = stock + ?, updated_at = ? WHERE id = ?')
                ->execute([$qty, Clock::nowUtcString(), $productId]);
            $pdo->prepare('INSERT INTO stock_movements (product_id, qty, type, note, created_by, created_at) VALUES (?, ?, \'adjustment\', ?, ?, ?)')
                ->execute([$productId, $qty, mb_substr($note, 0, 255), \App\Core\Auth::id(), Clock::nowUtcString()]);
            Audit::log('stock.adjust', 'product', $productId, ['qty' => $qty, 'note' => $note]);
        });
    }
}
