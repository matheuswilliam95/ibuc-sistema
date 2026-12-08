<?php

namespace App\Http\Controllers;

use App\Access\AccessControl;
use App\Models\AccessAssignment;
use App\Models\Classroom;
use App\Models\GuardianLink;
use App\Models\Person;
use App\Representation\FamilyPower;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

final class ProtectedPeopleController extends Controller
{
    private function data(Request $request, string $title): array
    {
        $access = app(AccessControl::class);
        $context = $access->current($request->user());

        $binding = $access->resolve($request->user(), $context);
        $region = $binding instanceof AccessAssignment ? $binding->region : null;

        return ['structurePageTitle' => $title, 'pageKey' => $context->kind === 'assignment' ? 'classrooms' : 'people', 'region' => $region, 'regions' => collect(),
            'currentContext' => $context, 'contextLabel' => $access->label($request->user(), $context), 'canCreateStructure' => false];
    }

    public function roster(Request $request, int $classroom): View
    {
        $context = app(AccessControl::class)->current($request->user());
        abort_unless(app(AccessControl::class)->permits($request->user(), $context, 'students.view'), 403);
        $record = app(AccessControl::class)->query($request->user(), $context, Classroom::class)->findOrFail($classroom);
        Gate::forUser($request->user())->authorize('view', [$record, $context]);

        return view('access.roster', $this->data($request, 'Alunos da turma') + ['classroom' => $record]);
    }

    public function person(Request $request, int $person): View
    {
        $context = app(AccessControl::class)->current($request->user());
        $record = app(AccessControl::class)->query($request->user(), $context, Person::class)->select('id', 'name')->findOrFail($person);
        Gate::forUser($request->user())->authorize('view', [$record, $context]);

        return view('access.person', $this->data($request, 'Acompanhamento') + ['person' => $record]);
    }

    public function family(Request $request): View
    {
        $access = app(AccessControl::class);
        $context = $access->current($request->user());
        $link = $access->resolve($request->user(), $context);
        abort_unless($link instanceof GuardianLink, 403);
        $powers = array_filter(FamilyPower::cases(), fn (FamilyPower $power) => $link->allows($power));
        $person = null;
        if (in_array(FamilyPower::View, $powers, true)) {
            $person = $access->query($request->user(), $context, Person::class)->select('id', 'name')->firstOrFail();
            Gate::forUser($request->user())->authorize('view', [$person, $context]);
        }

        return view('representation.family', $this->data($request, 'Meu dependente') + ['person' => $person, 'powers' => $powers]);
    }
}
