<?php

namespace App\Services\Backups;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Relaciona la carpeta de cada usuario en el servidor con su cuenta del CRM por el nombre: la carpeta se llama como la
 * persona y la cuenta guarda su nombre y apellidos. Da qué tanto se parecen (0 a 100 %) y la cuenta que más se parece.
 */
class SuaUserMatcher
{
    /** Desde este parecido la carpeta se le asigna a la cuenta (su foto, su nombre al pasar el cursor) */
    public const ASSIGN_FROM = 60;

    /** Palabras que no ayudan a distinguir a una persona */
    private const IGNORED = ['de', 'del', 'la', 'las', 'los', 'y'];

    /**
     * user: la cuenta asignada (si se parece lo suficiente y es una sola) · best: la que más se parece aunque no
     * alcance · ties: otras cuentas con el mismo parecido.
     *
     * @param  Collection<int, User>  $users
     * @return array{user: ?User, best: ?User, score: int, ties: list<string>}
     */
    public function match(string $folder, Collection $users): array
    {
        $ranked = $users
            ->map(fn (User $user): array => ['user' => $user, 'score' => $this->score($folder, $this->accountName($user))])
            ->filter(fn (array $row): bool => $row['score'] > 0)
            ->sortByDesc('score')
            ->values();
        $top = $ranked->first();
        if ($top === null) {
            return ['user' => null, 'best' => null, 'score' => 0, 'ties' => []];
        }
        $ties = $ranked->skip(1)->where('score', $top['score'])->map(fn (array $row): string => $this->accountName($row['user']))->values()->all();
        $assigned = $top['score'] >= self::ASSIGN_FROM && $ties === [];

        return ['user' => $assigned ? $top['user'] : null, 'best' => $top['user'], 'score' => $top['score'], 'ties' => $ties];
    }

    /**
     * Parecido entre el nombre de la carpeta y el de la cuenta: 100 si es el mismo nombre (sin importar acentos,
     * mayúsculas ni orden de las palabras). Si no, cuántas palabras comparten respecto a las de los dos nombres; una
     * palabra con una sola letra distinta (GEOVANY / GEOVANNY) cuenta casi completa.
     */
    public function score(string $folder, string $account): int
    {
        $a = $this->words($folder);
        $b = $this->words($account);
        if ($a === [] || $b === []) {
            return 0;
        }
        if (implode(' ', $a) === implode(' ', $b)) {
            return 100;
        }
        $free = $a;
        $shared = 0.0;
        foreach ($b as $word) {
            $bestKey = null;
            $bestCredit = 0.0;
            foreach ($free as $key => $candidate) {
                $credit = $this->credit($word, $candidate);
                if ($credit > $bestCredit) {
                    [$bestKey, $bestCredit] = [$key, $credit];
                }
            }
            if ($bestKey !== null) {
                $shared += $bestCredit;
                unset($free[$bestKey]);
            }
        }

        return (int) round(100 * 2 * $shared / (count($a) + count($b)));
    }

    public function accountName(User $user): string
    {
        return trim(preg_replace('/\s+/', ' ', $user->name.' '.$user->last_name));
    }

    /** @return list<string> */
    private function words(string $text): array
    {
        $plain = preg_replace('/[^a-z0-9 ]+/', ' ', Str::lower(Str::ascii($text)));
        $words = array_values(array_filter(explode(' ', $plain), fn (string $word): bool => $word !== '' && ! in_array($word, self::IGNORED, true)));
        sort($words);

        return $words;
    }

    private function credit(string $one, string $two): float
    {
        if ($one === $two) {
            return 1.0;
        }

        return min(strlen($one), strlen($two)) >= 4 && levenshtein($one, $two) === 1 ? 0.8 : 0.0;
    }
}
