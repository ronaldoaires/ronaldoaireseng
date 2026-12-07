<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductFile;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Free trial of a spreadsheet: a page made to be shared and the download of the
 * very workbook buyers get. No account needed: the workbook itself starts the
 * trial (LicenseController) and stays locked once it is over.
 */
class ProductTrialController extends Controller
{
    public function show(string $type, Product $product): View|RedirectResponse
    {
        abort_unless($product->isPublished() && $product->hasTrial(), 404);

        if ($product->type->segment() !== $type) {
            return redirect($product->trial_url, 301);
        }

        return view('site.products.trial', [
            'product' => $product,
            'trialDays' => (int) config('licenses.trial_days'),
            'extraFiles' => $product->trialExtraFiles(),
        ]);
    }

    public function download(Request $request, string $type, Product $product): StreamedResponse|RedirectResponse
    {
        abort_unless($product->isPublished() && $product->hasTrial(), 404);

        if ($product->type->segment() !== $type) {
            return redirect($product->trial_download_url, 301);
        }

        // Downloads from the admin do not count. Quietly: the product's updated_at stays put.
        if (! $request->user()?->isAdmin()) {
            $product->incrementQuietly('trial_downloads');
        }

        $file = $product->trialFile();

        return Storage::disk($file->disk)->download($file->path, $file->original_name ?: $product->slug.'.'.$file->extension(), [
            'Content-Type' => 'application/vnd.ms-excel.sheet.macroEnabled.12',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    /**
     * A file the trial hands out with the workbook (a tutorial). Only files marked in_trial.
     */
    public function file(string $type, Product $product, ProductFile $file): StreamedResponse
    {
        abort_unless($product->isPublished() && $product->hasTrial(), 404);
        abort_unless($product->type->segment() === $type, 404);
        abort_unless($product->trialExtraFiles()->contains('id', $file->id), 404);

        return Storage::disk($file->disk)->download($file->path, $file->original_name ?: $product->slug.'.'.$file->extension(), [
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
