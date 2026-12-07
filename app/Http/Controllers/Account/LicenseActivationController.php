<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\LicenseActivation;
use App\Models\Product;
use App\Services\LicenseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The buyer frees a computer from their spreadsheet key (new computer,
 * formatted Windows), so the key can be activated somewhere else.
 */
class LicenseActivationController extends Controller
{
    public function destroy(Request $request, Product $product, LicenseActivation $activation, LicenseService $licenses): RedirectResponse
    {
        $purchase = LibraryController::purchaseOrFail($request, $product);

        abort_unless($activation->purchase_id === $purchase->id, 404);

        $licenses->release($activation);

        return redirect()
            ->route('account.library.show', ['product' => $product->slug])
            ->with('license_status', "{$activation->displayName()} foi liberado. A chave pode ser ativada em outro computador.");
    }
}
