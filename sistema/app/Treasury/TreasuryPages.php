<?php

namespace App\Treasury;

use App\Profiles\ProfilePages;
use Illuminate\Http\Request;

final class TreasuryPages
{
    public function __construct(private readonly ProfilePages $pages, private readonly TreasuryAccess $access) {}

    public function data(Request $request, string $title, string $tab, string $ability = TreasuryAccess::VIEW): array
    {
        $data = $this->pages->data($request, $title, 'treasury');
        $unit = $this->access->unit($request->user(), $data['currentContext'], $ability);

        return $data + ['unit' => $unit, 'treasuryTab' => $tab];
    }
}
