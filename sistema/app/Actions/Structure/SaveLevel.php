<?php

namespace App\Actions\Structure;

use App\Access\AccessContext;
use App\Models\Level;
use App\Models\Region;
use App\Models\User;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class SaveLevel
{
    public function create(User $actor, AccessContext $context, ?Region $region, array $input): Level
    {
        Gate::forUser($actor)->authorize('create', [Region::class, $context, 'level', $region]);
        abort_unless($region, 404);
        $editionId = filter_var($input['curriculum_edition_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
        $sublevel = isset($input['parent_level_id']) && $input['parent_level_id'] !== '';
        $placement = Validator::make($input, [
            'curriculum_edition_id' => ['required', 'integer', Rule::exists('curriculum_editions', 'id')->where('region_id', $region->id)],
            'parent_level_id' => ['nullable', 'integer', Rule::exists('levels', 'id')->where('region_id', $region->id)
                ->where('curriculum_edition_id', $editionId)->whereNull('parent_level_id')],
            'local_unit_id' => ['nullable', Rule::requiredIf($sublevel), Rule::prohibitedIf(! $sublevel), 'integer',
                Rule::exists('local_units', 'id')->where('region_id', $region->id)],
        ], [
            'curriculum_edition_id.exists' => 'Escolha uma edição desta regional.',
            'parent_level_id.exists' => 'Escolha um nível principal desta edição.',
            'local_unit_id.required' => 'Escolha o núcleo do subnível.',
            'local_unit_id.exists' => 'Escolha um núcleo desta regional.',
        ])->validate();
        $fields = $this->details($input, $sublevel);

        return $this->persist(fn () => Level::create(['region_id' => $region->id] + $placement + $fields)->refresh());
    }

    public function update(User $actor, AccessContext $context, Level $level, array $input): Level
    {
        Gate::forUser($actor)->authorize('update', [$level, $context]);
        $fields = $this->details($input, $level->parent_level_id !== null);

        return $this->persist(function () use ($level, $fields) {
            $level->update($fields);

            return $level->refresh();
        });
    }

    private function details(array $input, bool $sublevel): array
    {
        $data = array_map(fn ($value) => is_string($value) ? trim($value) : $value, $input);
        if (isset($data['code']) && is_string($data['code'])) {
            $data['code'] = strtoupper($data['code']);
        }
        $code = $sublevel ? '/^[A-Z0-9][A-Z0-9._-]{1,39}$/' : '/^[A-Z0-9][A-Z0-9_-]{1,39}$/';

        return Validator::make($data, [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'code' => ['required', 'string', 'regex:'.$code],
            'position' => ['required', 'integer', 'between:1,32767'],
            'min_age' => ['required', 'integer', 'between:0,120'],
            'max_age' => ['required', 'integer', 'between:0,120', 'gte:min_age'],
        ], [
            'required' => 'Preencha este campo.', 'integer' => 'Informe um número inteiro.',
            'regex' => $sublevel ? 'Use de 2 a 40 letras sem acentos, números, pontos, hífens ou sublinhados.'
                : 'Use de 2 a 40 letras sem acentos, números, hífens ou sublinhados.',
            'gte' => 'A idade máxima deve ser igual ou maior que a mínima.',
            'between' => 'Informe um valor entre :min e :max.',
        ])->validate();
    }

    private function persist(Closure $write): Level
    {
        try {
            return DB::transaction($write, 3);
        } catch (QueryException $exception) {
            $state = $exception->errorInfo[0] ?? '';
            $detail = $exception->errorInfo[2] ?? '';
            $errors = match (true) {
                $state === '23505' && str_contains($detail, '_position_unique') => ['position' => 'Esta posição já está em uso no mesmo grupo.'],
                $state === '23505' && str_contains($detail, '_code_unique') => ['code' => 'Este código já está em uso neste contexto.'],
                $state === '23P01' && str_contains($detail, 'levels_no_sublevel_age_overlap') => ['min_age' => 'Esta faixa se sobrepõe à de outro subnível deste nível e núcleo.'],
                $state === '23P01' => ['min_age' => 'Esta faixa de idade se sobrepõe a outro nível da mesma edição.'],
                str_contains($detail, 'levels_sublevel_age_within_parent') => ['min_age' => 'A faixa do subnível deve estar dentro da faixa do nível principal.'],
                str_contains($detail, 'levels_parent_age_contains_sublevels') => ['min_age' => 'A faixa do nível principal deve abranger os subníveis existentes.'],
                str_contains($detail, 'levels_parent_must_be_main_level') => ['parent_level_id' => 'Selecione um nível principal desta edição.'],
                $state === '23503' => ['structure' => 'As opções não pertencem ao mesmo núcleo, regional ou edição. Confira a seleção.'],
                default => null,
            };
            if ($errors === null) {
                throw $exception;
            }
            throw ValidationException::withMessages($errors);
        }
    }
}
