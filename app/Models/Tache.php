<?php

namespace App\Models;

use App\Concerns\Auditable;
use App\Enums\Priorite;
use App\Enums\SourceTache;
use App\Enums\StatutTache;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * @property int $id
 * @property string $reference
 * @property SourceTache $source
 * @property string $titre
 * @property int|null $responsable_id
 * @property int|null $departement_id
 * @property int|null $site_id
 * @property CarbonInterface $date_due
 * @property Priorite $priorite
 * @property StatutTache $statut
 * @property string|null $statut_approbation
 * @property CarbonInterface|null $fait_le
 */
class Tache extends Model
{
    use Auditable;

    protected $fillable = [
        'reference',
        'source',
        'origine_type',
        'origine_id',
        'titre',
        'description',
        'instruction',
        'section_reference_id',
        'departement_id',
        'site_id',
        'lieu',
        'responsable_id',
        'cree_par_id',
        'date_due',
        'heure_due',
        'priorite',
        'statut',
        'statut_approbation',
        'soumise_le',
        'approuve_par_id',
        'approuve_le',
        'motif_refus',
        'justification_demande',
        'cout_estime',
        'recurrence',
        'modele_id',
        'est_modele',
        'fait_le',
        'fait_par_id',
        'quantite',
        'unite',
        'commentaire',
        'photo_chemin',
        'motif_id',
        'motif_precision',
        'justifie_le',
        'justifie_par_id',
        'motif_valide',
        'valide_par_id',
        'escalade_niveau',
        'escalade_le',
        'dde_reference',
        'dde_statut',
        'dde_valide_par_id',
        'dde_valide_le',
        'dde_observation',
        'plantation_id',
        'plan_ligne_id',
        'culture_plan_key',
        'culture_plan_version',
        'animal_id',
        'animal_plan_key',
        'animal_plan_version',
        'animal_plan_cycle',
        'ordre_travail_id',
    ];

    protected function casts(): array
    {
        return [
            'source' => SourceTache::class,
            'priorite' => Priorite::class,
            'statut' => StatutTache::class,
            'date_due' => 'date',
            'soumise_le' => 'datetime',
            'approuve_le' => 'datetime',
            'fait_le' => 'datetime',
            'justifie_le' => 'datetime',
            'escalade_le' => 'datetime',
            'dde_valide_le' => 'datetime',
            'est_modele' => 'boolean',
            'motif_valide' => 'boolean',
            'quantite' => 'decimal:4',
            'cout_estime' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<Departement, $this> */
    public function departement(): BelongsTo
    {
        return $this->belongsTo(Departement::class);
    }

    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    /** @return BelongsTo<User, $this> */
    public function responsable(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsable_id');
    }

    /** @return BelongsTo<User, $this> */
    public function createur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cree_par_id');
    }

    /** @return BelongsTo<User, $this> */
    public function approbateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approuve_par_id');
    }

    /** @return BelongsTo<MotifNonExecution, $this> */
    public function motif(): BelongsTo
    {
        return $this->belongsTo(MotifNonExecution::class, 'motif_id');
    }

    /** @return BelongsTo<SectionReference, $this> */
    public function sectionReference(): BelongsTo
    {
        return $this->belongsTo(SectionReference::class);
    }

    /** @return MorphTo<Model, $this> */
    public function origine(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return HasMany<TacheEvenement, $this> */
    public function evenements(): HasMany
    {
        return $this->hasMany(TacheEvenement::class)->orderBy('created_at');
    }

    /** @return HasMany<TacheIntervenant, $this> */
    public function intervenants(): HasMany
    {
        return $this->hasMany(TacheIntervenant::class);
    }

    /** @return BelongsTo<User, $this> */
    public function ddeValidePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dde_valide_par_id');
    }

    /** @return BelongsTo<Plantation, $this> */
    public function plantation(): BelongsTo
    {
        return $this->belongsTo(Plantation::class);
    }

    /** @return BelongsTo<PlanLigne, $this> */
    public function planLigne(): BelongsTo
    {
        return $this->belongsTo(PlanLigne::class);
    }

    /** @return BelongsTo<OrdreTravail, $this> */
    public function ordreTravail(): BelongsTo
    {
        return $this->belongsTo(OrdreTravail::class);
    }

    /** @param Builder<Tache> $query */
    public function scopeOuvertes(Builder $query): void
    {
        $query->where('statut', StatutTache::AFaire);
    }

    /** @param Builder<Tache> $query */
    public function scopeDuJour(Builder $query, mixed $date = null): void
    {
        $query->whereDate('date_due', $date ?? today());
    }

    /** @param Builder<Tache> $query */
    public function scopeEnRetard(Builder $query): void
    {
        $query->ouvertes()->whereDate('date_due', '<', today());
    }

    public function estEnRetard(): bool
    {
        $statut = $this->getAttribute('statut');
        $dateDue = $this->getAttribute('date_due');

        return $statut === StatutTache::AFaire
            && $dateDue instanceof CarbonInterface
            && $dateDue->isBefore(today());
    }

    public function joursDeRetard(): int
    {
        $dateDue = $this->getAttribute('date_due');

        return $this->estEnRetard() && $dateDue instanceof CarbonInterface
            ? (int) $dateDue->diffInDays(today())
            : 0;
    }

    public function escaladeDue(): bool
    {
        $priorite = $this->getAttribute('priorite');

        return $priorite instanceof Priorite
            && $this->joursDeRetard() > $priorite->delaiEscalade();
    }

    /** @param array<string, mixed> $donnees */
    public function journaliserEvenement(string $type, string $resume, array $donnees = []): void
    {
        $user = auth()->user();

        $this->evenements()->create([
            'type' => $type,
            'user_id' => $user?->id,
            'user_nom' => $user instanceof User ? $user->name : 'système',
            'resume' => $resume,
            'donnees' => $donnees ?: null,
        ]);
    }

    protected function resumeAudit(string $action): string
    {
        return "{$this->reference} - {$this->titre} - {$action}";
    }
}
