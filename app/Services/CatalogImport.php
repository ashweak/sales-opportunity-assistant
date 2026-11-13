<?php

namespace App\Services;

use App\Models\Business;
use App\Models\Import;
use App\Models\Product;
use App\Support\Audit;
use App\Support\Money;
use App\Support\RuleViolation;
use Illuminate\Support\Facades\DB;

/**
 * CSV import: preview → validate → explicit confirmation (plan §4).
 * Columns: sku,name,category,price,cost,opening_stock,active
 * New products get an opening-stock movement; existing SKUs update catalog fields only.
 */
class CatalogImport
{
    const COLUMNS = ['sku', 'name', 'category', 'price', 'cost', 'opening_stock', 'active'];
    const MAX_ROWS = 1000;

    public static function preview(Business $b, string $path, string $filename, int $userId): Import
    {
        $fh = fopen($path, 'r');
        if (! $fh) {
            throw new RuleViolation('Could not read the file.');
        }
        $header = fgetcsv($fh, 0, ',', '"', '');
        if (! $header) {
            throw new RuleViolation('The file is empty.');
        }
        $header = array_map(fn ($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))), $header);
        $missing = array_diff(['sku', 'name', 'price'], $header);
        if ($missing) {
            throw new RuleViolation('Missing required column(s): '.implode(', ', $missing).'. Download the sample CSV for the format.');
        }

        $rows = [];
        $errors = [];
        $seen = [];
        $line = 1;
        while (($cells = fgetcsv($fh, 0, ',', '"', '')) !== false) {
            $line++;
            if (count(array_filter($cells, fn ($c) => trim((string) $c) !== '')) === 0) {
                continue;
            }
            if (count($rows) + count($errors) >= self::MAX_ROWS) {
                $errors[] = ['line' => $line, 'messages' => ['Too many rows; import at most '.self::MAX_ROWS.' at a time.']];
                break;
            }
            $r = [];
            foreach ($header as $i => $h) {
                if (in_array($h, self::COLUMNS, true)) {
                    $r[$h] = trim((string) ($cells[$i] ?? ''));
                }
            }
            $msgs = [];
            $sku = $r['sku'] ?? '';
            if ($sku === '' || mb_strlen($sku) > 64 || ! preg_match('/^[A-Za-z0-9._\-]+$/', $sku)) {
                $msgs[] = 'SKU is required (letters, numbers, . _ - only, max 64).';
            } elseif (isset($seen[strtolower($sku)])) {
                $msgs[] = "Duplicate SKU in file (also on line {$seen[strtolower($sku)]}).";
            }
            $name = $r['name'] ?? '';
            if ($name === '' || mb_strlen($name) > 120) {
                $msgs[] = 'Name is required (max 120 characters).';
            }
            if (preg_match('/^[=+\-@]/', $name) || preg_match('/^[=+\-@]/', $r['category'] ?? '')) {
                $msgs[] = 'Name/category cannot start with = + - or @.';
            }
            $price = Money::parse($r['price'] ?? '');
            if ($price === null || $price <= 0) {
                $msgs[] = 'Price must be a positive amount like 150 or 150.50.';
            }
            $cost = null;
            if (($r['cost'] ?? '') !== '') {
                $cost = Money::parse($r['cost']);
                if ($cost === null) {
                    $msgs[] = 'Cost must be an amount like 90 or 90.25 (or blank).';
                }
            }
            $stock = 0;
            if (($r['opening_stock'] ?? '') !== '') {
                if (! ctype_digit($r['opening_stock']) || (int) $r['opening_stock'] > 100000) {
                    $msgs[] = 'Opening stock must be a whole number from 0 to 100000.';
                } else {
                    $stock = (int) $r['opening_stock'];
                }
            }
            $active = ! in_array(strtolower($r['active'] ?? 'yes'), ['0', 'no', 'false', 'inactive'], true);

            if ($msgs) {
                $errors[] = ['line' => $line, 'sku' => $sku, 'messages' => $msgs];
            } else {
                $seen[strtolower($sku)] = $line;
                $rows[] = ['line' => $line, 'sku' => $sku, 'name' => $name, 'category' => ($r['category'] ?? '') ?: null,
                    'price' => $price, 'cost' => $cost, 'opening_stock' => $stock, 'active' => $active];
            }
        }
        fclose($fh);

        $existing = Product::withoutGlobalScopes()->where('business_id', $b->id)->pluck('sku')->map(fn ($s) => strtolower($s))->flip();
        foreach ($rows as &$row) {
            $row['exists'] = isset($existing[strtolower($row['sku'])]);
        }
        unset($row);

        $newCount = collect($rows)->where('exists', false)->count();
        $limit = $b->planLimits()['products'];
        $current = Product::withoutGlobalScopes()->where('business_id', $b->id)->count();
        if ($current + $newCount > $limit) {
            $errors[] = ['line' => 0, 'messages' => ["Your plan allows {$limit} products; this import would make ".($current + $newCount).'.']];
        }

        return Import::create([
            'business_id' => $b->id, 'user_id' => $userId, 'filename' => mb_substr($filename, 0, 200),
            'rows_total' => count($rows) + count($errors), 'rows_valid' => count($rows),
            'rows' => $rows, 'errors' => $errors,
        ]);
    }

    public static function confirm(Import $import): array
    {
        if ($import->status !== 'previewed') {
            throw new RuleViolation('This import was already handled.');
        }
        if (! empty($import->errors)) {
            throw new RuleViolation('Fix the rows with errors and upload again. Nothing was imported.');
        }
        $b = Business::findOrFail($import->business_id);
        $created = 0;
        $updated = 0;
        DB::transaction(function () use ($import, $b, &$created, &$updated) {
            foreach ($import->rows as $r) {
                $p = Product::withoutGlobalScopes()->where('business_id', $b->id)->where('sku', $r['sku'])->first();
                if ($p) {
                    $costChanged = $r['cost'] !== null && $r['cost'] !== $p->cost;
                    $p->fill(['name' => $r['name'], 'category' => $r['category'], 'price' => $r['price'], 'active' => $r['active']]);
                    if ($r['cost'] !== null) {
                        $p->cost = $r['cost'];
                        $p->cost_updated_at = now();
                    }
                    $p->save();
                    if ($costChanged) {
                        OfferService::reviewAfterCostChange($b, $p->id);
                    }
                    $updated++;
                } else {
                    $p = Product::create([
                        'business_id' => $b->id, 'sku' => $r['sku'], 'name' => $r['name'], 'category' => $r['category'],
                        'price' => $r['price'], 'cost' => $r['cost'], 'cost_updated_at' => $r['cost'] !== null ? now() : null,
                        'active' => $r['active'],
                    ]);
                    StockService::ensureBalance($p);
                    if ($r['opening_stock'] > 0) {
                        StockService::post($p, 'opening', $r['opening_stock'], 'CSV import '.$import->filename);
                    }
                    $created++;
                }
            }
            $import->update(['status' => 'confirmed', 'confirmed_at' => now()]);
        });
        Audit::log('catalog.import', $import, ['created' => $created, 'updated' => $updated], $b->id);

        return [$created, $updated];
    }
}
