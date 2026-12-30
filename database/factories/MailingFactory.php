<?php

namespace Database\Factories;

use App\Models\Mailing;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Mailing>
 */
class MailingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'subject' => 'Saiu uma versão nova da planilha',
            'body' => '<p>A versão nova já está na sua biblioteca.</p>',
            'button_label' => null,
            'button_url' => null,
            'is_essential' => false,
            'include_trials' => false,
        ];
    }

    /**
     * Notice about a bought product: ignores the news opt-out of the buyers.
     */
    public function essential(): static
    {
        return $this->state(fn () => ['is_essential' => true]);
    }

    public function withTrials(): static
    {
        return $this->state(fn () => ['include_trials' => true]);
    }
}
