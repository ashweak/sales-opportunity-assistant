<?php

use App\Models\Business;
use App\Models\CaptionDraft;
use App\Models\Offer;
use App\Services\OrderService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;

// Expire pending requests past their approval deadline (also enforced lazily on each app request).
Artisan::command('orders:expire', function () {
    $this->info('Expired '.OrderService::expireDue().' pending request(s).');
})->purpose('Expire overdue pending requests and release stock');

// End offers whose end date has passed (public requests are already refused at request time).
Artisan::command('offers:close-ended', function () {
    $n = Offer::withoutGlobalScopes()->where('status', 'published')->whereHas('currentVersion', fn ($q) => $q->withoutGlobalScopes()->where('ends_at', '<=', now()))
        ->update(['status' => 'ended']);
    $this->info("Ended {$n} offer(s).");
})->purpose('Mark offers past their end date as ended');

// Retention (provisional defaults, plan §11)
Artisan::command('soa:prune', function () {
    $drafts = Offer::withoutGlobalScopes()->where('status', 'draft')->whereNull('current_version_id')->where('updated_at', '<', now()->subDays(30))->get();
    foreach ($drafts as $d) {
        $d->items()->withoutGlobalScopes()->delete();
        $d->delete();
    }
    $captions = CaptionDraft::withoutGlobalScopes()->where('updated_at', '<', now()->subDays(30))->delete();
    $ai = DB::table('ai_usage')->where('created_at', '<', now()->subDays(400))->delete();
    $sec = DB::table('audit_logs')->whereIn('action', ['auth.login'])->where('created_at', '<', now()->subMonths(12))->delete();
    $this->info("Pruned {$drafts->count()} unused drafts, {$captions} caption drafts, {$ai} AI usage rows, {$sec} security log rows.");
})->purpose('Apply provisional retention defaults');

// Account closure: delete businesses whose 30-day recovery window has passed.
Artisan::command('soa:purge-closed {--dry-run}', function () {
    $due = Business::where('status', 'closing')->where('closure_requested_at', '<', now()->subDays(30))->get();
    foreach ($due as $b) {
        $this->line(($this->option('dry-run') ? '[dry-run] ' : '')."Deleting business #{$b->id} {$b->name}");
        if (! $this->option('dry-run')) {
            DB::transaction(function () use ($b) {
                DB::table('deletion_markers')->insert(['business_id' => $b->id, 'deleted_at' => now()]);
                Storage::disk('public')->deleteDirectory("products/{$b->id}");
                $ids = DB::table('returns')->where('business_id', $b->id)->pluck('id');
                DB::table('return_items')->whereIn('return_id', $ids)->delete();
                foreach (['returns', 'payment_records', 'order_status_events', 'reservations', 'order_items', 'orders', 'offer_versions',
                    'offer_items', 'offers', 'caption_drafts', 'campaign_events', 'opportunity_dismissals', 'imports', 'stock_movements',
                    'stock_balances', 'compatible_pairs', 'category_pairs', 'products', 'ai_usage', 'support_grants', 'audit_logs', 'memberships'] as $t) {
                    DB::table($t)->where('business_id', $b->id)->delete();
                }
                $b->delete();
            });
        }
    }
    $this->info($due->count().' business(es) processed.');
})->purpose('Delete closed accounts after the recovery window');

// Logical backup of every table to a gzipped JSON file.
Artisan::command('soa:backup {--path=}', function () {
    $tables = collect(DB::connection()->getSchemaBuilder()->getTableListing())
        ->map(fn ($t) => str_contains($t, '.') ? substr($t, strrpos($t, '.') + 1) : $t)
        ->reject(fn ($t) => in_array($t, ['migrations', 'sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs'], true))->values();
    $dump = ['created_at' => now()->toIso8601String(), 'app' => config('app.name'), 'tables' => []];
    foreach ($tables as $t) {
        $dump['tables'][$t] = DB::table($t)->get()->map(fn ($r) => (array) $r)->all();
    }
    $path = $this->option('path') ?: storage_path('app/backups/backup-'.now()->format('Ymd-His').'.json.gz');
    @mkdir(dirname($path), 0700, true);
    file_put_contents($path, gzencode(json_encode($dump, JSON_UNESCAPED_UNICODE)));
    // rolling 30 days
    foreach (glob(storage_path('app/backups/backup-*.json.gz')) as $f) {
        if (filemtime($f) < now()->subDays(30)->timestamp) {
            unlink($f);
        }
    }
    $this->info("Backup written: $path (".count($tables).' tables). Copy it off this device; a same-device copy is not enough.');
})->purpose('Write a full logical backup');

// Restore into an EMPTY database only — never over newer orders.
Artisan::command('soa:restore {file} {--connection=}', function () {
    $conn = DB::connection($this->option('connection') ?: config('database.default'));
    $raw = @file_get_contents($this->argument('file'));
    $dump = $raw ? json_decode(gzdecode($raw) ?: $raw, true) : null;
    if (! $dump || empty($dump['tables'])) {
        $this->error('Not a valid backup file.');

        return 1;
    }
    foreach (['users', 'businesses', 'orders'] as $t) {
        if ($conn->getSchemaBuilder()->hasTable($t) && $conn->table($t)->exists()) {
            $this->error("Target database already contains {$t}. Restore only into an empty, migrated database.");

            return 1;
        }
    }
    $order = ['users', 'businesses', 'memberships', 'support_grants', 'products', 'compatible_pairs', 'category_pairs', 'stock_balances',
        'stock_movements', 'imports', 'opportunity_dismissals', 'offers', 'offer_items', 'offer_versions', 'orders', 'order_items',
        'reservations', 'order_status_events', 'payment_records', 'returns', 'return_items', 'campaign_events', 'caption_drafts',
        'ai_usage', 'audit_logs', 'deletion_markers', 'password_reset_tokens'];
    $tables = array_unique(array_merge(array_intersect($order, array_keys($dump['tables'])), array_keys($dump['tables'])));
    $conn->transaction(function () use ($conn, $tables, $dump) {
        foreach ($tables as $t) {
            foreach (array_chunk($dump['tables'][$t] ?? [], 200) as $chunk) {
                $conn->table($t)->insert($chunk);
            }
        }
        // Re-apply recorded deletions so restored data never resurrects deleted accounts.
        if (! empty($dump['tables']['deletion_markers'])) {
            foreach ($dump['tables']['deletion_markers'] as $m) {
                $conn->table('businesses')->where('id', $m['business_id'])->delete();
            }
        }
    });
    $this->info('Restored '.count($tables).' tables from backup taken '.$dump['created_at'].'.');
})->purpose('Restore a backup into an empty database');

Schedule::command('orders:expire')->everyFiveMinutes();
Schedule::command('offers:close-ended')->hourly();
Schedule::command('soa:backup')->dailyAt('02:00');
Schedule::command('soa:prune')->dailyAt('03:00');
Schedule::command('soa:purge-closed')->dailyAt('03:30');
