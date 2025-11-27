<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\OrdenesProduccion;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

class OrdenesProduccionController extends Controller
{

    public function registrarOrdenProduccion(Request $request)
    {
        $this->validate($request, [
            'orden' => 'required|string',
            'total_unidades' => 'required|integer',
        ]);
        // DISTRIBUCIÓN DE DATOS
        $datos = $request->all();
        $ordenProduccion = $datos['orden'];
        $totalUnidades = $datos['total_unidades'];

        try {
            $orden = DB::transaction(function () use ($ordenProduccion, $totalUnidades) {
                return OrdenesProduccion::create([
                    'orden' => $ordenProduccion,
                    'total_unidades' => $totalUnidades,
                ]);
            });
             return response()->json([
            'ok' => true,
            'respuesta' => 'Orden de Produccion registrada exitosamente',
            'data' => $orden
        ], 201);
        } catch (\Throwable $e) {
            Log::error('Error al registrar la Orden de Produccion', $datos);
            return response()->json([
                'ok' => false,
                'respuesta' => 'Error al registrar la Orden de Produccion',
            ], 500);
        }

       
    }
}
