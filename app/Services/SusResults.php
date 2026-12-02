<?php

namespace App\Services;

use App\Models\SusResponse;
use Illuminate\Support\Collection;

/**
 * The figures a SUS study reports, for everyone and for each kind of user. Only people who used
 * resiTrack themselves are scored; those who only watched a demo get a row of their own at the end.
 */
class SusResults
{
    /**
     * Score from, grade, adjective, acceptability: Sauro (2018), https://measuringu.com/interpret-sus-score/
     * It prints an adjective only where a new one starts; the rows between repeat it.
     */
    public const BANDS = [
        [84.1, 'A+', 'Best Imaginable', 'Acceptable'],
        [80.8, 'A', 'Excellent', 'Acceptable'],
        [78.9, 'A-', 'Good', 'Acceptable'],
        [77.2, 'B+', 'Good', 'Acceptable'],
        [74.1, 'B', 'Good', 'Acceptable'],
        [72.6, 'B-', 'Good', 'Acceptable'],
        [71.1, 'C+', 'Good', 'Acceptable'],
        [65.0, 'C', 'OK', 'Marginal'],
        [62.7, 'C-', 'OK', 'Marginal'],
        [51.7, 'D', 'OK', 'Marginal'],
        [25.1, 'F', 'Poor', 'Not Acceptable'],
        [0.0, 'F', 'Worst Imaginable', 'Not Acceptable'],
    ];

    /** The average of all systems measured with SUS. */
    public const AVERAGE = 68;

    public const WATCHED_LABEL = 'Only watched the demo (not counted above)';

    /**
     * @return array{groups: list<array<string, mixed>>, statements: list<array{text: string, mean: float|null, positive: bool}>, watched: int}
     */
    public function summary(): array
    {
        $questions = array_keys(SusResponse::STATEMENTS);
        [$tried, $watched] = SusResponse::query()->get(['id', 'role', 'device', 'score', ...$questions])
            ->partition(fn (SusResponse $response) => $response->countsInScore());

        $groups = [$this->group('Everyone who tried resiTrack', $tried)];

        foreach (SusResponse::ROLES as $role => $label) {
            $groups[] = $this->group($label, $tried->where('role', $role));
        }

        $groups[] = $this->group(self::WATCHED_LABEL, $watched);

        return [
            'groups' => $groups,
            'statements' => array_map(fn (string $question, int $index) => [
                'text' => SusResponse::STATEMENTS[$question],
                'mean' => $tried->isEmpty() ? null : round((float) $tried->avg($question), 2),
                'positive' => $index % 2 === 0,
            ], $questions, array_keys($questions)),
            'watched' => $watched->count(),
        ];
    }

    /**
     * @param  Collection<int, SusResponse>  $responses
     * @return array<string, mixed>
     */
    private function group(string $label, Collection $responses): array
    {
        $scores = $responses->map(fn (SusResponse $response) => (float) $response->score)->values();
        $count = $scores->count();
        $mean = $count > 0 ? $scores->sum() / $count : null;

        // The sample standard deviation (n - 1), as spreadsheets' STDEV does.
        $deviation = $count > 1 && $mean !== null
            ? sqrt($scores->sum(fn (float $score) => ($score - $mean) ** 2) / ($count - 1))
            : null;

        return [
            'label' => $label,
            'count' => $count,
            'mean' => $mean === null ? null : round($mean, 2),
            'deviation' => $deviation === null ? null : round($deviation, 2),
            'lowest' => $scores->min(),
            'highest' => $scores->max(),
            ...self::interpret($mean),
        ];
    }

    /** @return array{grade: string|null, adjective: string|null, acceptability: string|null} */
    public static function interpret(?float $mean): array
    {
        foreach (self::BANDS as [$from, $grade, $adjective, $acceptability]) {
            if ($mean !== null && round($mean, 1) >= $from) {
                return compact('grade', 'adjective', 'acceptability');
            }
        }

        return ['grade' => null, 'adjective' => null, 'acceptability' => null];
    }
}
