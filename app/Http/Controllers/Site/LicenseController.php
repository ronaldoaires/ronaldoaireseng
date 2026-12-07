<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Rules\NotDisposableEmail;
use App\Services\LicenseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * License API called by the spreadsheets (/api/licencas/...). No session,
 * no CSRF token: what protects it is that a key or a trial only ever
 * unlocks the computer that asked, and every answer is signed.
 *
 * Decided outcomes (trial over, seats full, refunded...) are 200 with a
 * signed payload the workbook shows as is. Malformed requests are 422 with
 * a plain message, never signed.
 */
class LicenseController extends Controller
{
    public function __construct(private LicenseService $licenses) {}

    public function trial(Request $request): JsonResponse
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);

        $data = $request->validate([
            ...$this->clientRules(),
            'terms' => ['required', 'string', 'max:20'],
            'email' => [
                'required',
                'string',
                'max:255',
                Rule::email()->rfcCompliant(strict: true)->preventSpoofing(),
                new NotDisposableEmail,
            ],
        ], $this->messages());

        $product = $this->productOrFail($data['product']);

        return $this->signed($this->licenses->startTrial($product, $data['email'], $data));
    }

    public function activate(Request $request): JsonResponse
    {
        $data = $request->validate([
            ...$this->clientRules(),
            'terms' => ['required', 'string', 'max:20'],
            'key' => ['required', 'string', 'max:40'],
        ], $this->messages());

        $product = $this->productOrFail($data['product']);

        return $this->signed($this->licenses->activate($product, $data['key'], $data));
    }

    public function check(Request $request): JsonResponse
    {
        $data = $request->validate([
            ...$this->clientRules(),
            'key' => ['nullable', 'string', 'max:40'],
        ], $this->messages());

        $product = $this->productOrFail($data['product']);

        return $this->signed($this->licenses->check($product, $data['key'] ?? null, $data));
    }

    /**
     * Fields every call of the workbook sends.
     *
     * @return array<string, array<int, mixed>>
     */
    private function clientRules(): array
    {
        return [
            'product' => ['required', 'string', 'max:120'],
            'machine' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/'],
            'machine_name' => ['nullable', 'string', 'max:100'],
            'app_version' => ['nullable', 'string', 'max:20'],
            'nonce' => ['nullable', 'string', 'regex:/^[A-Za-z0-9]{8,64}$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function messages(): array
    {
        return [
            'email.required' => 'Informe seu e-mail.',
            'email.email' => 'Este e-mail não parece válido.',
            'key.required' => 'Informe a chave de ativação.',
            'terms.required' => 'Aceite a licença de uso na planilha para continuar. Se a mensagem continuar, baixe a versão mais nova pelo site.',
            'machine.regex' => 'Código do computador inválido. Baixe a planilha de novo pelo site.',
        ];
    }

    private function productOrFail(string $slug): Product
    {
        $product = LicenseService::findProduct($slug);

        abort_unless($product !== null, 404, 'Planilha não encontrada.');

        return $product;
    }

    /**
     * @param  array<string, mixed>  $answer
     */
    private function signed(array $answer): JsonResponse
    {
        return response()->json($this->licenses->sign($answer))
            ->header('Cache-Control', 'no-store');
    }
}
