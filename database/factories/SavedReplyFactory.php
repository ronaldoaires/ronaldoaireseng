<?php

namespace Database\Factories;

use App\Enums\SavedReplyKind;
use App\Models\SavedReply;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SavedReply>
 */
class SavedReplyFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'kind' => SavedReplyKind::Answer,
            'title' => 'Onde comprar o ebook',
            'text' => '{usuario}, o ebook está no link do meu perfil!',
        ];
    }

    public function thanks(): static
    {
        return $this->state(fn () => ['kind' => SavedReplyKind::Thanks, 'title' => null, 'text' => 'Valeu, {usuario}!']);
    }
}
