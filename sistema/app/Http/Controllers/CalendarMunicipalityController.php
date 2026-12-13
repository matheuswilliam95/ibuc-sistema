<?php

namespace App\Http\Controllers;

use App\Access\AccessControl;
use App\Calendar\CalendarPages;
use App\Calendar\IbgeMunicipalities;
use App\Models\Region;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use UnexpectedValueException;

final class CalendarMunicipalityController extends Controller
{
    public function __construct(
        private readonly CalendarPages $pages,
        private readonly AccessControl $access,
        private readonly IbgeMunicipalities $ibge,
    ) {}

    public function index(Request $request): View
    {
        $data = $this->data($request, 'Municípios dos feriados');
        $municipalities = $data['holidayRegion']?->calendarMunicipalities()->orderBy('name')->orderBy('id')->get() ?? collect();

        return view('calendar.holidays.index', $data + compact('municipalities'));
    }

    public function create(Request $request): View
    {
        $data = $this->data($request, 'Adicionar município');
        abort_unless($data['holidayRegion'], 404);
        $municipalities = $this->municipalities();
        $available = $municipalities === null ? null : array_diff_key(
            $municipalities, $data['holidayRegion']->calendarMunicipalities()->pluck('id', 'ibge_code')->all(),
        );

        return view('calendar.holidays.create', $data + compact('available'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->data($request, 'Adicionar município');
        $region = $data['holidayRegion'];
        abort_unless($region, 404);
        $input = $request->validate([
            'ibge_code' => ['required', 'integer', 'between:1000000,9999999'],
        ], ['ibge_code.required' => 'Escolha um município.']);
        $municipalities = $this->municipalities();
        $municipality = $municipalities[$input['ibge_code']] ?? null;
        if ($municipality === null) {
            throw ValidationException::withMessages(['ibge_code' => $municipalities === null
                ? 'O IBGE está temporariamente indisponível. Tente novamente.'
                : 'Escolha um município da lista.']);
        }

        $region->calendarMunicipalities()->firstOrCreate(['ibge_code' => $input['ibge_code']], $municipality);

        return redirect()->route('calendar.holidays.index', $data['filters'])
            ->with('status', $municipality['name'].' foi vinculado aos feriados da regional.');
    }

    public function destroy(Request $request, int $municipality): RedirectResponse
    {
        $data = $this->data($request, 'Municípios dos feriados');
        abort_unless($data['holidayRegion'], 404);
        $data['holidayRegion']->calendarMunicipalities()->findOrFail($municipality)->delete();

        return redirect()->route('calendar.holidays.index', $data['filters'])->with('status', 'Município desvinculado dos feriados da regional.');
    }

    private function data(Request $request, string $title): array
    {
        $data = $this->pages->data($request, $title);
        $context = $data['currentContext'];
        abort_unless($this->access->permits($request->user(), $context, 'organization.manage'), 403);
        $regions = $this->access->query($request->user(), $context, Region::class)->orderBy('name')->orderBy('id')->get();
        $requested = (int) ($data['filters']['holiday_region'] ?? 0);
        $holidayRegion = $requested ? $regions->firstWhere('id', $requested) : $regions->first();
        abort_if($requested && ! $holidayRegion, 404);

        $data['filters'] = Arr::except($data['filters'], ['holiday_region', 'page', 'q']);
        if ($data['binding']->scope === 'global' && $holidayRegion) {
            $data['filters']['holiday_region'] = $holidayRegion->id;
        }

        return $data + ['holidayRegion' => $holidayRegion, 'holidaySetupRegions' => $regions];
    }

    private function municipalities(): ?array
    {
        try {
            return $this->ibge->all();
        } catch (ConnectionException|RequestException|UnexpectedValueException) {
            return null;
        }
    }
}
