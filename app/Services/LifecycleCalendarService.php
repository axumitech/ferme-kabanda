<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class LifecycleCalendarService
{
    /**
     * @return list<array{id: string, tache: string, jour_debut: int, jour_fin: int, intervalle: int, phase: string, instruction: string, priorite: string}>
     */
    public function readCsv(UploadedFile $file, int $duration): array
    {
        $handle = fopen($file->getRealPath(), 'r');
        if ($handle === false) {
            throw ValidationException::withMessages(['fichier' => 'Impossible de lire le fichier.']);
        }
        $lines = [];
        try {
            $first = (string) fgets($handle);
            $delimiter = substr_count($first, ';') >= substr_count($first, ',') ? ';' : ',';
            $headers = array_map(fn ($header): string => trim((string) $header, "\xEF\xBB\xBF \r\n\t"), str_getcsv($first, $delimiter, '"', ''));
            $required = ['tache', 'jour_debut', 'jour_fin', 'intervalle', 'phase', 'instruction', 'priorite'];
            if (count(array_unique($headers)) !== count($headers) || array_diff($required, $headers) !== []) {
                throw ValidationException::withMessages(['fichier' => 'Colonnes manquantes ou répétées. Téléchargez le modèle CSV.']);
            }
            while (($row = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
                if (count($row) === 1 && blank($row[0])) {
                    continue;
                }
                if (count($row) !== count($headers)) {
                    throw ValidationException::withMessages(['fichier' => 'Nombre de colonnes incorrect à la ligne '.(count($lines) + 2).'.']);
                }
                $line = array_combine($headers, $row);
                $line['id'] = (string) Str::uuid();
                $lines[] = $line;
                if (count($lines) > 200) {
                    throw ValidationException::withMessages(['fichier' => 'Le fichier dépasse 200 opérations. Utilisez les intervalles pour les tâches répétées.']);
                }
            }
        } finally {
            fclose($handle);
        }

        return $this->validateLines($lines, $duration);

    }

    /**
     * @param  array<mixed>  $lines
     * @return list<array{id: string, tache: string, jour_debut: int, jour_fin: int, intervalle: int, phase: string, instruction: string, priorite: string}>
     */
    public function validateLines(array $lines, int $duration): array
    {
        $data = Validator::make(['lignes' => $lines], [
            'lignes' => ['required', 'array', 'min:1', 'max:200'],
            'lignes.*.id' => ['required', 'string', 'max:64', 'regex:/^[a-zA-Z0-9_-]+$/', 'distinct'],
            'lignes.*.tache' => ['required', 'string', 'max:180'],
            'lignes.*.jour_debut' => ['required', 'integer', 'min:1', 'max:'.$duration],
            'lignes.*.jour_fin' => ['required', 'integer', 'gte:lignes.*.jour_debut', 'max:'.$duration],
            'lignes.*.intervalle' => ['required', 'integer', 'min:1', 'max:3650'],
            'lignes.*.phase' => ['required', 'string', 'max:80'],
            'lignes.*.instruction' => ['required', 'string', 'max:5000'],
            'lignes.*.priorite' => ['required', Rule::in(['planifiee', 'normale', 'elevee', 'urgente'])],
        ])->validate();

        return array_values(array_map(fn (array $line): array => [
            'id' => $line['id'], 'tache' => $line['tache'],
            'jour_debut' => (int) $line['jour_debut'], 'jour_fin' => (int) $line['jour_fin'],
            'intervalle' => (int) $line['intervalle'], 'phase' => $line['phase'],
            'instruction' => $line['instruction'], 'priorite' => $line['priorite'],
        ], $data['lignes']));
    }
}
