<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Free sample PDF of a product: a page made to be shared on social media and
 * the download itself. Anyone can download it, no account needed.
 */
class ProductSampleController extends Controller
{
    public function show(string $type, Product $product): View|RedirectResponse
    {
        abort_unless($product->isPublished() && $product->hasSample(), 404);

        if ($product->type->segment() !== $type) {
            return redirect($product->sample_url, 301);
        }

        return view('site.products.sample', ['product' => $product]);
    }

    public function download(Request $request, string $type, Product $product): StreamedResponse|RedirectResponse
    {
        abort_unless($product->isPublished() && $product->hasSample(), 404);

        if ($product->type->segment() !== $type) {
            return redirect($product->sample_download_url, 301);
        }

        // Downloads from the admin do not count. Quietly: the product's updated_at stays put.
        if (! $request->user()?->isAdmin()) {
            $product->incrementQuietly('sample_downloads');
        }

        return Storage::disk('public')->download($product->preview_pdf_path, $product->sampleFileName(), [
            'Content-Type' => 'application/pdf',
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
