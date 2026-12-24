<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{AnneeAcademique, Frais, Promotion};

class AdminController extends Controller
{
    public function referentiels()
    {
        return [
            'annees' => AnneeAcademique::orderBy('libelle')->get(),
            'promotions' => Promotion::orderBy('code')->get(),
            'frais' => Frais::all(),
        ];
    }
}
