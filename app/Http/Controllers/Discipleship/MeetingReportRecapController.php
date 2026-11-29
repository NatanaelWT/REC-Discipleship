<?php

namespace App\Http\Controllers\Discipleship;

use App\Http\Controllers\Controller;
use App\Services\DgMeetingReports\DgMeetingReportExportService;
use App\Services\DgMeetingReports\DgMeetingReportRecapPageData;
use App\Services\Discipleship\CurrentDiscipleshipScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class MeetingReportRecapController extends Controller
{
    public function index(
        Request $request,
        DgMeetingReportRecapPageData $pageData,
        CurrentDiscipleshipScope $scope,
    ): Response|View {
        $pageTitle = 'Jurnal Temu DG';
        $data = [
            ...$pageData->forCurrentContext($request),
            'pageTitle' => $pageTitle,
            'renderAsTabPanel' => true,
        ];

        if ($request->header('X-Discipleship-Fragment') === 'tab') {
            return response(view('discipleship.meeting-reports.recap', $data)->render());
        }

        return view('discipleship.journals.workspace', [
            ...$data,
            'activeTab' => 'meeting',
            'currentPage' => 'dg_reports_recap',
            'panelView' => 'discipleship.meeting-reports.recap',
            'tabBranchId' => $scope->tabBranchId($request),
        ]);
    }

    public function export(Request $request, DgMeetingReportExportService $exporter): BinaryFileResponse|RedirectResponse
    {
        return $exporter->export($request);
    }

}
