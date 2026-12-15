<?php

namespace App\Http\Controllers;

use App\Models\Workspace;
use Illuminate\Http\Request;

class SwitchWorkspaceController extends Controller
{
    public function __invoke(Request $request, Workspace $workspace)
    {
        abort_unless($request->user()->switchWorkspace($workspace), 404);

        return redirect()->route('dashboard');
    }
}
