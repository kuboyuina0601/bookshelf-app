<?php

namespace App\Http\Controllers;

use App\Services\ReadingReportService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReportController extends Controller
{
    /**
     * ログインユーザーのマイ読書レポートを表示する。
     */
    public function index(Request $request, ReadingReportService $service): View
    {
        return view('reports.index', ['stats' => $service->build($request->user())]);
    }
}
