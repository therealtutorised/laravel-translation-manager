<?php

namespace HighSolutions\TranslationManager\Ai;

/**
 * Spending caps for the AI button, per day and per month, in US dollars.
 *
 * The cost of each answer is worked out from the token counts the API
 * returns and the configured prices, and added up in a file in the tool's
 * storage folder, so the caps hold for every user of the application and
 * survive deploys. A request starts only while both caps have money left;
 * the last one may go over by the cost of one batch.
 */
class Budget
{

    /**
     * @param  float|null  $day  Dollars per day; null for no cap.
     * @param  float|null  $month  Dollars per calendar month; null for no cap.
     * @param  array{input?: float, output?: float, cache_write?: float, cache_read?: float}  $prices  Dollars per million tokens.
     */
    public function __construct(
        protected string $directory,
        protected ?float $day,
        protected ?float $month,
        protected array $prices,
    ) {
    }

    /**
     * @throws AiException  A cap is used up.
     */
    public function check(): void
    {
        $spent = $this->spent();

        if ($this->day !== null && $spent['day'] >= $this->day) {
            throw new AiException(trans('translation-manager::panel.ai.errors.budgetDay', ['limit' => $this->day]));
        }

        if ($this->month !== null && $spent['month'] >= $this->month) {
            throw new AiException(trans('translation-manager::panel.ai.errors.budgetMonth', ['limit' => $this->month]));
        }
    }

    /**
     * Dollars spent today and this month.
     *
     * @return array{day: float, month: float}
     */
    public function spent(): array
    {
        $json = @file_get_contents($this->file());

        return $this->current($json === false ? null : json_decode($json, true));
    }

    /**
     * Add the cost of one answer, from its `usage` object.
     */
    public function spend(array $usage): void
    {
        $cost = $this->cost($usage);
        if ($cost <= 0) {
            return;
        }

        if (!is_dir($this->directory)) {
            @mkdir($this->directory, 0775, true);
        }

        $handle = @fopen($this->file(), 'c+');
        if ($handle === false) {
            return;
        }

        try {
            flock($handle, LOCK_EX);
            $spent = $this->current(json_decode((string) stream_get_contents($handle), true));

            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, json_encode([
                'day' => now()->format('Y-m-d'),
                'day_usd' => $spent['day'] + $cost,
                'month' => now()->format('Y-m'),
                'month_usd' => $spent['month'] + $cost,
            ]));
            fflush($handle);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * Dollars for one answer. With a fallback, `iterations` lists every
     * attempt, priced here at the configured model's rates.
     */
    public function cost(array $usage): float
    {
        $parts = is_array($usage['iterations'] ?? null) && $usage['iterations'] !== [] ? $usage['iterations'] : [$usage];

        $cost = 0.0;
        foreach ($parts as $part) {
            $cost += ((int) ($part['input_tokens'] ?? 0) * (float) ($this->prices['input'] ?? 0)
                + (int) ($part['output_tokens'] ?? 0) * (float) ($this->prices['output'] ?? 0)
                + (int) ($part['cache_creation_input_tokens'] ?? 0) * (float) ($this->prices['cache_write'] ?? 0)
                + (int) ($part['cache_read_input_tokens'] ?? 0) * (float) ($this->prices['cache_read'] ?? 0)) / 1_000_000;
        }

        return $cost;
    }

    /**
     * The saved totals, with an old day or month counted as zero.
     */
    protected function current(mixed $saved): array
    {
        $saved = is_array($saved) ? $saved : [];

        return [
            'day' => ($saved['day'] ?? null) === now()->format('Y-m-d') ? (float) ($saved['day_usd'] ?? 0) : 0.0,
            'month' => ($saved['month'] ?? null) === now()->format('Y-m') ? (float) ($saved['month_usd'] ?? 0) : 0.0,
        ];
    }

    protected function file(): string
    {
        return $this->directory . '/ai-spending.json';
    }

}
