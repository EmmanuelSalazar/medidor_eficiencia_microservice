<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\ReservaCapacidad;
use App\Models\OrdenesProduccion;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use Illuminate\Support\Facades\Log;
class CapacidadController extends Controller
{
    private $REINTENTOS;
    private $URL_SERVER;

    public function __construct() {
        $this->REINTENTOS = 5;
        $this->URL_SERVER = env('DESTINITY_SERVER');
    }

    public function procesarReserva(Request $request) {
        $URL_DESTINO = $this->URL_SERVER . '/CREATE/almacenarRegistroOperaciones.php';
        // VALIDAR DATOS ENTRANTES
        $this->validate($request,[
            'orden.unidadesDisponibles' => 'required|numeric',
            'unidadesProducidas' => 'required|numeric|min:0',
            'operario' => 'required|integer',
            'orden.orden' => 'required|string',
            'referencia' => 'required',
            'adicionales' => 'nullable',
            'modulo' => 'required',
        ]);
        // DISTRIBUIR DATOS ENTRANTES
        $datos = $request->all();
        $unidades_solicitadas = $datos['unidadesProducidas'];
        $userID = (int) $datos['operario'];
        $orden_produccion = $datos['orden']['orden'];
        $capacidad_maxima = (int) $datos['orden']['unidadesDisponibles'];
        $datos_a_destino = [
            'operario' => $userID,
            'unidadesProducidas' => $unidades_solicitadas,
            'referencia' => $datos['referencia'],
            'adicionales' => $datos['adicionales'] ?? null,
            'modulo' => $datos['modulo'],
        ];
        $verificar_orden = OrdenesProduccion::where('orden', $orden_produccion)->first();
        if(!$verificar_orden) {
            OrdenesProduccion::create([
                'orden' => $orden_produccion,
                'total_unidades' => $capacidad_maxima,
            ]);
        }
        // CONSULTAR LA CAPACIDAD ASOCIADA AL OPERARIO EN LA ORDEN DE PRODUCCIÓN
        $capacidad_actual_usada = ReservaCapacidad::where('orden_produccion', $orden_produccion)
            ->where('user_id', $userID)
            ->sum('unidades_entregadas');

        $espacio_disponible = $capacidad_maxima - $capacidad_actual_usada;

        if ($unidades_solicitadas > $espacio_disponible) {
            return response()->json([
                'ok' => false,
                'respuesta' => 'Has superado el número de unidades disponible de la orden, la capacidad restante es de ' . $espacio_disponible . ' unidades'
            ], 409);
        }

        $reserva = ReservaCapacidad::create([
            'unidades_entregadas' => $unidades_solicitadas,
            'orden_produccion' => $orden_produccion,
            'user_id' => $userID,
            'referencia_destino_id' => null,
        ]);

        $httpClient = new Client();

        for ($i = 0; $i < $this->REINTENTOS; $i++) {
    try {
        $response = $httpClient->post($URL_DESTINO, [
            'json' => $datos_a_destino,
            'timeout' => 5
        ]);
        
        if ($response->getStatusCode() < 300) {
            $body_content = $response->getBody()->getContents();
            $body_destino = json_decode($body_content, true);
            
            // 🛑 1. Validación de JSON y CLAVE (Nueva posición y lógica)
            if (!is_array($body_destino) || !isset($body_destino['id_del_recurso_creado'])) {
                
                // Si la respuesta es exitosa pero el cuerpo no es el esperado, logueamos y salimos.
                Log::error('FALLO_DECODIFICACION_JSON: El destino devolvió un formato inesperado.', [
                    'status' => $response->getStatusCode(),
                    'contenido_bruto' => $body_content,
                    'datos_enviados' => $datos_a_destino
                ]);
                break; // Rompemos el bucle para ir al rollback
            }
            
            // 2. Asignación SEGURA (Solo si la validación pasó)
            $id_destino = $body_destino['id_del_recurso_creado'];

            if ($id_destino) {
                $reserva->update([
                    'referencia_destino_id' => $id_destino
                ]);
            }
            return response()->json($body_destino, 200);
        }
        break; // Si el status code es >= 300, salimos y hacemos rollback
    } catch (ConnectException $e) {
        // ... (lógica de reintento) ...
    } catch (\Exception $e) {
        // ... (lógica de error fatal) ...
        // Aquí $body_destino es null, por lo que debes quitarlo del array de log
        Log::error('ERROR_ENVIO: Se produjo un error inesperado al intentar conectar con el servidor de validacion', [
            'error' => $e->getMessage(),
            'stack_trace' => $e->getTraceAsString(),
            'datos_enviados' => $datos_a_destino,
            // 'respuesta' => $body_destino, // 🛑 Quitar esta línea ya que $body_destino es null aquí
        ]);
        return response()->json([
            'ok' => false, 
            'respuesta' => 'No se pudo conectar con el servidor de validacion, por favor, intente de nuevo más tarde',
            'error' => $e->getMessage()
        ], 500);
    }
    
    // ... (El rollback y Log::error('FALLO_ENVIO:...') se ejecutan aquí)
}
    }
    public function actualizarReserva(Request $request) {
        $URL_DESTINO = $this->URL_SERVER . '/UPDATE/actualizarRegistroOperacion.php';
        $envio_exitoso = false;
        // VALIDAR DATOS
        $this->validate($request,[
            'unidadesProducidas' => 'required|numeric|min:0',
            'op_id' => 'required|integer',
        ]);
        $datos = $request->all();
        $nueva_cantidad = (int) $datos['unidadesProducidas'];
        $userID = (int) $datos['op_id'];
        $referencia_id = $datos['regProd_id'];

        // OBTENER INFORMACIÓN DE LA ORDEN
         $reserva_a_actualizar = ReservaCapacidad::where('referencia_destino_id', $referencia_id)
            ->first();
        $orden_produccion = $reserva_a_actualizar->orden_produccion;
        $orden_produccion_registro = OrdenesProduccion::where('orden', $orden_produccion)->first();
        if (!$orden_produccion_registro) {
            return response()->json(['ok' => false, 'respuesta' => 'La orden de producción asociada no se encontró en el sistema.'], 404);
        }
        $capacidad_maxima = $orden_produccion_registro->total_unidades;
        // ENCONTRAR Y VALIDAR LAS UNIDADES EXISTENTES
        $reserva_existente = ReservaCapacidad::where('orden_produccion', $orden_produccion)
            ->where('user_id', $userID)
            ->where('referencia_destino_id','!=' , $referencia_id)
            ->sum('unidades_entregadas');

        
       
        if (!$reserva_a_actualizar) {
            Log::warning('RESERVA_NO_ENCONTRADA: Intento de actualizar un ID de destino que no existe localmente.', ['ref_id' => $referencia_id]);
            return response()->json(['ok' => false, 'respuesta' => 'No se encontró una reserva válida para actualizar'], 404);
        }

        $cantidad_previa = $reserva_a_actualizar->unidades_entregadas;

        $capacidad_actual_usada = $reserva_existente + $nueva_cantidad;

        if ($capacidad_actual_usada > $capacidad_maxima) {
            return response()->json([
                'ok' => false,
                'respuesta' => 'Has superado el número de unidades disponible de la orden, la capacidad restante es de ' . ($capacidad_maxima - $capacidad_actual_usada) . ' unidades'
            ], 409);
        }
       // ACTUALIZAR SI NO SE SUPERA EL LIMITE
        $reserva_a_actualizar->update([
            'unidades_entregadas' => $nueva_cantidad,
        ]);
        // CONSTRUIR ARRAY DE DATOS A ENVIAR AL SERVER DE DESTINO
        $datos_a_destino = [
            'regProd_id' => $referencia_id,
            'unidadesProducidas' => $nueva_cantidad,
            'ref_id' => $datos['ref_id'],
            'horario' => $datos['horario'],
            'modulo' => $datos['modulo'],
            'meta' => $datos['meta'],
            'op_id' => $datos['op_id'],
        ];

        $httpClient = new Client();

        for($i = 0; $i < $this->REINTENTOS; $i++) {
            try {
                $response = $httpClient->put($URL_DESTINO, [
                    'json' => $datos_a_destino,
                    'timeout' => 5
                ]);
                if($response->getStatusCode() < 300) {
                    $envio_exitoso = true;
                    return response()->json([
                        'ok' => true,
                        'respuesta' => 'El registro ha sido actualizado con exito :D'
                    ], 200);
                }
                break;
            } catch (ConnectException $e) {
                if($i < $this->REINTENTOS - 1) {
                    sleep(1);
                    continue;
                }
            } catch (\Exception $e) {
                Log::error('ERROR_FATAL_GUZZLE', ['msg' => $e->getMessage()]);
       } 
       
        if (!$envio_exitoso) {
            
            Log::error('FALLO_ENVIO_ROLLBACK: Se revierte la actualización local.', [
                'orden' => $orden_produccion,
                'user_id' => $userID,
                'revertido_a' => $cantidad_previa,
            ]);
            
            // 🛑 REVERTIR EL UPDATE LOCAL AL VALOR PREVIO
            $reserva_a_actualizar->update([
                'unidades_entregadas' => $cantidad_previa,
            ]);

            return response()->json([
                'ok' => false,
                'respuesta' => "El Servidor de Destino no pudo procesar la solicitud. Intentelo denuevo mas tarde"
            ], 503);
        }
        }
    }
}
