<?php

namespace App\Http\Controllers;

use App\Models\Report;
use App\Support\ReportPreviewLink;
use Illuminate\Support\Facades\Auth;

/**
 * Report (aduan) management.
 *
 * The interactive CRUD/flow is handled by Livewire components
 * (App\Livewire\Aduan\ReportIndex / ReportForm / ReportShow). This controller
 * renders the page wrappers that mount those components and supplies the
 * listing scope for each index variant.
 */
class ReportController extends Controller
{
    public function index()
    {
        return view('aduan.index', ['scope' => 'all', 'username' => null]);
    }

    public function indexUser()
    {
        return view('aduan.index', ['scope' => 'user', 'username' => Auth::user()->username]);
    }

    public function indexDihantar()
    {
        return view('aduan.index', ['scope' => 'dihantar', 'username' => null]);
    }

    public function indexUntukTindakan()
    {
        return view('aduan.index', ['scope' => 'tindakan', 'username' => null]);
    }

    /**
     * Officer's own work history: aduan they resolved. Same listing component,
     * same search/filters — only the scope differs.
     */
    public function indexSelesai()
    {
        return view('aduan.index', [
            'scope' => 'selesai',
            'username' => null,
            'title' => 'Senarai Aduan',
            'crumb' => 'Senarai Aduan',
        ]);
    }

    public function create()
    {
        return view('aduan.create');
    }

    public function edit(Report $report)
    {
        $this->authorize('update', $report);

        return view('aduan.edit', compact('report'));
    }

    public function show(Report $report)
    {
        $this->authorize('view', $report);

        return view('aduan.show', compact('report'));
    }

    /**
     * Public, read-only aduan preview reached from the email link (signed URL,
     * no login). Shows the aduan details only; taking action still needs login.
     */
    public function publicView(string $token)
    {
        $report = ReportPreviewLink::resolve($token);

        // Unknown, revoked and expired tokens all answer 404 on purpose: a
        // distinct response for an expired link would confirm to anyone probing
        // tokens that the aduan exists.
        abort_if($report === null, 404);

        $report->load(['category', 'status', 'reportBy:id,name,email,tel_no,ldap_bahagian', 'attachments']);

        return view('aduan.public-view', compact('report'));
    }

    /**
     * Lesson-learn knowledge base (mounts the Livewire component).
     */
    public function lessonLearn()
    {
        return view('aduan.lesson_learn');
    }
}
