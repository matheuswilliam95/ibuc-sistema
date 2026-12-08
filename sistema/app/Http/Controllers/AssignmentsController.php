<?php

namespace App\Http\Controllers;

use App\Access\AccessControl;
use App\Access\AssignmentManager;
use App\Models\Region;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class AssignmentsController extends Controller
{
    public function index(Request $request, AccessControl $access, AssignmentManager $manager): View
    {
        $context = $access->current($request->user());
        $filter = $request->validate(['region' => ['nullable', 'integer']]);
        $regions = $access->query($request->user(), $context, Region::class)->orderBy('name')->get();
        $region = isset($filter['region']) ? $regions->firstWhere('id', (int) $filter['region']) : $regions->first();
        abort_if(isset($filter['region']) && ! $region, 404);

        return view('access.assignments', ['structurePageTitle' => 'Atribuições', 'pageKey' => 'assignments',
            'regions' => collect(), 'region' => $region, 'currentContext' => $context,
            'contextLabel' => $access->label($request->user(), $context), 'canCreateStructure' => false,
            'assignments' => $manager->manageable($request->user(), $context)->with(['user:id,name', 'region', 'localUnit', 'classroom'])->orderBy('id')->get()]);
    }

    public function revoke(Request $request, int $assignment, AccessControl $access, AssignmentManager $manager): RedirectResponse
    {
        $request->validate(['region' => ['nullable', 'integer']]);
        $manager->revoke($request->user(), $access->current($request->user()), $assignment);

        return redirect()->route('access.assignments', ['region' => $request->integer('region') ?: null])->with('status', 'Atribuição revogada. As próximas operações que dependiam dela serão recusadas.');
    }
}
