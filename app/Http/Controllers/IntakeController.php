<?php

namespace App\Http\Controllers;

use App\Services\Intake\IntakeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class IntakeController extends Controller
{
    /** Reads a dropped email or document and returns the case fields found in it (New Instructions page). */
    public function read(Request $r, IntakeService $intake)
    {
        abort_unless($r->user()->canEdit('cases'), 403);
        // Any file type is accepted: unknown ones are stored with the case but not read.
        $r->validate(['document' => 'required|file|max:25600'], [
            'document.max' => 'The file must be 25 MB or smaller.',
            'document.uploaded' => 'The file could not be uploaded. It may be larger than the server allows.',
        ]);

        $result = $intake->read($r->file('document'), $r->user()->id);

        DB::table('audit_events')->insert([
            'user_id' => $r->user()->id,
            'action' => $result['ai'] ? 'AI-read an instruction document' : 'Read an instruction document',
            'record_id' => null,
            'created_at' => now(),
        ]);

        return response()->json($result);
    }
}
