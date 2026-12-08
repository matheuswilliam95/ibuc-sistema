<?php

namespace App\Livewire;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Http\Middleware\EnsureStructureDemo;
use App\Models\Classroom;
use App\Models\Person;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class ClassroomRoster extends Component
{
    #[Locked]
    public int $classroomId;

    #[Locked]
    public string $contextKey;

    public string $search = '';

    public function boot(): void
    {
        app(EnsureStructureDemo::class)->assertAllowed(request());
        abort_unless(auth()->user(), 401);
    }

    public function mount(int $classroomId): void
    {
        $this->classroomId = $classroomId;
        $this->contextKey = app(AccessControl::class)->current(auth()->user())->key();
        $this->authorizedClassroom();
    }

    private function authorizedContext(): AccessContext
    {
        $access = app(AccessControl::class);
        $context = $access->current(auth()->user());
        abort_unless($context->key() === $this->contextKey && $access->permits(auth()->user(), $context, 'students.view'), 403);

        return $context;
    }

    private function authorizedClassroom(): Classroom
    {
        $context = $this->authorizedContext();
        $classroom = app(AccessControl::class)->query(auth()->user(), $context, Classroom::class)->findOrFail($this->classroomId);
        Gate::forUser(auth()->user())->authorize('view', [$classroom, $context]);

        return $classroom;
    }

    public function openPerson(int $personId): void
    {
        $classroom = $this->authorizedClassroom();
        $context = $this->authorizedContext();
        $person = $this->people($context, $classroom)->findOrFail($personId);
        Gate::forUser(auth()->user())->authorize('view', [$person, $context]);
        $this->redirectRoute('access.person', ['person' => $person->id]);
    }

    private function people(AccessContext $context, Classroom $classroom): Builder
    {
        return app(AccessControl::class)->query(auth()->user(), $context, Person::class)
            ->whereHas('classroomLinks', fn ($q) => $q->where('classroom_id', $classroom->id)->where('starts_at', '<=', now())
                ->where(fn ($period) => $period->whereNull('ends_at')->orWhere('ends_at', '>', now())));
    }

    public function render(): View
    {
        $classroom = $this->authorizedClassroom();
        $this->validate(['search' => ['string', 'max:120']]);
        $term = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($this->search));
        $query = $this->people($this->authorizedContext(), $classroom)
            ->when($term !== '', fn ($q) => $q->where('name', 'ilike', '%'.$term.'%'));

        return view('livewire.classroom-roster', ['classroom' => $classroom,
            'people' => $query->select('people.id', 'people.name')->orderBy('name')->get()]);
    }
}
