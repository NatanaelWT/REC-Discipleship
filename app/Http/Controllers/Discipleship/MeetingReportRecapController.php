<?php

namespace App\Http\Controllers\Discipleship;

use App\Http\Controllers\Controller;
use App\Services\DgMeetingReports\DgMeetingReportExportService;
use App\Services\DgMeetingReports\DgMeetingReportRecapPageData;
use App\Services\Discipleship\CurrentDiscipleshipScope;
use Illuminate\Http\JsonResponse;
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
        $detailParams = [];
        $tabBranchId = $scope->tabBranchId($request);
        if ($tabBranchId !== null) {
            $detailParams['branch_id'] = $tabBranchId;
        }
        $rekapCabang = trim((string) $request->query('rekap_cabang', ''));
        if ($rekapCabang !== '') {
            $detailParams['rekap_cabang'] = $rekapCabang;
        }

        $data = [
            ...$pageData->forCurrentContext($request),
            'pageTitle' => $pageTitle,
            'renderAsTabPanel' => true,
            'recapDetailUrl' => route('discipleship.reports-recap.detail', $detailParams),
        ];

        if ($request->header('X-Discipleship-Fragment') === 'tab') {
            return response(view('discipleship.meeting-reports.recap', $data)->render());
        }

        return view('discipleship.journals.workspace', [
            ...$data,
            'activeTab' => 'meeting',
            'currentPage' => 'dg_reports_recap',
            'panelView' => 'discipleship.meeting-reports.recap',
            'tabBranchId' => $tabBranchId,
        ]);
    }

    public function detail(Request $request, DgMeetingReportRecapPageData $pageData): JsonResponse
    {
        $detailScope = trim((string) $request->query('scope', ''));
        $detailKey = trim((string) $request->query('key', ''));
        $detail = $pageData->detailForCurrentContext($request, $detailScope, $detailKey);
        if ($detail === null) {
            abort(404);
        }

        return response()->json([
            'title' => $detail['title'],
            'meta' => $detail['meta'],
            'html' => view('discipleship.meeting-reports.partials.report-table', [
                'rows' => $detail['rows'],
                'emptyMessage' => $detail['empty_message'],
            ])->render(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function export(Request $request, DgMeetingReportExportService $exporter): BinaryFileResponse|RedirectResponse
    {
        return $exporter->export($request);
    }
}
