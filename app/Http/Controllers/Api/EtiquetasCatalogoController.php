<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\WpEtiquetaCatalogReader;
use App\Support\ServicioFacetSlug;
use App\Support\WpEtiquetasCatalog;
use Illuminate\Http\JsonResponse;

class EtiquetasCatalogoController extends Controller
{
    public function __construct(
        private readonly WpEtiquetaCatalogReader $wpFacetTerms,
    ) {}

    public function show(): JsonResponse
    {
        return response()->json([
            'data' => WpEtiquetasCatalog::toApi(),
            'meta' => [
                'servicioWpIdToSlug' => ServicioFacetSlug::allWpIdToSlug(),
                'wpFacetTerms' => $this->wpFacetTerms->groupedCatalog(),
            ],
        ]);
    }
}