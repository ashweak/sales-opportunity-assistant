<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Import;
use App\Services\CatalogImport;
use App\Support\Tenant;
use Illuminate\Http\Request;

class ImportController extends Controller
{
    public function create()
    {
        return view('app.import.create', ['recent' => Import::latest()->limit(5)->get()]);
    }

    public function sample()
    {
        $csv = "sku,name,category,price,cost,opening_stock,active\n"
            ."MUG-01,Ceramic Mug,Mugs,180,95,24,yes\n"
            ."TEA-01,Calamansi Tea (10 bags),Tea,120,60,30,yes\n"
            ."NB-A5,A5 Dotted Notebook,Stationery,150,70,40,yes\n";

        return response($csv, 200, ['Content-Type' => 'text/csv', 'Content-Disposition' => 'attachment; filename="sample-products.csv"']);
    }

    public function preview(Request $r)
    {
        $r->validate(['file' => 'required|file|mimes:csv,txt|mimetypes:text/csv,text/plain,application/csv,application/vnd.ms-excel|max:1024']);
        $f = $r->file('file');
        $import = CatalogImport::preview(Tenant::business(), $f->getRealPath(), $f->getClientOriginalName(), $r->user()->id);

        return redirect()->route('app.import.show', $import);
    }

    public function show(Import $import)
    {
        return view('app.import.show', compact('import'));
    }

    public function confirm(Import $import)
    {
        [$c, $u] = CatalogImport::confirm($import);

        return redirect()->route('app.products.index')->with('success', "Import complete: {$c} added, {$u} updated.");
    }

    public function discard(Import $import)
    {
        if ($import->status === 'previewed') {
            $import->update(['status' => 'discarded']);
        }

        return redirect()->route('app.import.create')->with('success', 'Import discarded. Nothing was changed.');
    }
}
