<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Cod;
use App\Models\CodType;
use App\Models\Department;
use App\Models\Location;
use App\Models\Site;
use App\Models\User;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        return view('admin.index', [
            'counts' => [
                'users' => User::query()->count(),
                'cods' => Cod::query()->count(),
                'departments' => Department::query()->count(),
                'sites' => Site::query()->count(),
                'locations' => Location::query()->count(),
                'cod_types' => CodType::query()->count(),
            ],
            'title' => __('admin.dashboard.title'),
        ]);
    }
}
