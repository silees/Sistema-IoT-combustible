<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ChatPublicoController extends Controller
{
    public function responder(Request $request, LecturaController $lecturaController)
    {
        $request->validate([
            'mensaje' => 'required|string|max:300',
        ]);

        // 1. Obtener datos actuales de las estaciones
        $respuestaEstaciones = $lecturaController->obtenerTodasEstaciones();
        $datosEstaciones = json_decode($respuestaEstaciones->getContent(), true);

        if (!is_array($datosEstaciones) || empty($datosEstaciones)) {
            return response()->json([
                'respuesta' => 'No hay datos de estaciones disponibles en este momento.',
                'fuente' => 'sin_datos',
            ], 200);
        }

        $preguntaOriginal = trim($request->input('mensaje'));
        $preguntaLower = mb_strtolower($preguntaOriginal, 'UTF-8');

        // 2. Respuesta directa desde los datos de estaciones (rápida y sin depender de red externa)
        $respuestaDirecta = $this->resolverPreguntaDirecta($preguntaLower, $datosEstaciones);
        if ($respuestaDirecta !== null) {
            return response()->json([
                'respuesta' => $respuestaDirecta,
                'fuente' => 'datos_directos',
            ], 200);
        }

        // 3. Consultar Groq con lista de modelos activos para preguntas más abiertas
        $apiKey = config('services.groq.key') ?: env('GROQ_API_KEY');

        if (!empty($apiKey)) {
            $promptSistema = "Eres un asistente breve y claro para conductores sobre disponibilidad de combustible.\n"
                . "Usa UNICAMENTE los datos del JSON proporcionado. No inventes porcentajes, litros ni estados.\n"
                . "Responde siempre en español.";

            $contenidoUsuario = "Datos actuales de estaciones (JSON):\n"
                . json_encode($datosEstaciones, JSON_UNESCAPED_UNICODE)
                . "\n\nPregunta del conductor: " . $preguntaOriginal;

            $modelosGroq = [
                'openai/gpt-oss-20b',
                'qwen/qwen3.8-27b',
                'openai/gpt-oss-120b',
            ];

            foreach ($modelosGroq as $modelo) {
                try {
                    $res = Http::withToken($apiKey)
                        ->connectTimeout(4)
                        ->timeout(8)
                        ->post('https://api.groq.com/openai/v1/chat/completions', [
                            'model' => $modelo,
                            'temperature' => 0.2,
                            'max_tokens' => 200,
                            'messages' => [
                                ['role' => 'system', 'content' => $promptSistema],
                                ['role' => 'user', 'content' => $contenidoUsuario],
                            ],
                        ]);

                    if ($res->successful()) {
                        $textoIa = data_get($res->json(), 'choices.0.message.content');
                        if (!empty($textoIa)) {
                            return response()->json([
                                'respuesta' => trim($textoIa),
                                'fuente' => "groq_{$modelo}",
                            ], 200);
                        }
                    }

                    Log::warning('ChatPublico: Groq devolvio respuesta no exitosa', [
                        'modelo' => $modelo,
                        'status' => $res->status(),
                        'body' => $res->body(),
                    ]);
                } catch (\Throwable $e) {
                    Log::warning('ChatPublico: fallo al conectar con Groq', [
                        'modelo' => $modelo,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }

        // 4. Respaldo local automático si no hay clave o hubo fallo/timeout en todos los modelos
        return response()->json([
            'respuesta' => $this->respuestaRespaldo($preguntaLower, $datosEstaciones),
            'fuente' => 'respaldo_local',
        ], 200);
    }

    private function resolverPreguntaDirecta(string $pregunta, array $estaciones): ?string
    {
        $conLectura = [];
        foreach ($estaciones as $est) {
            if (isset($est['ultima_lectura']['porcentaje']) && is_numeric($est['ultima_lectura']['porcentaje'])) {
                $conLectura[] = [
                    'nombre' => $est['nombre'] ?? 'Estación',
                    'ubicacion' => $est['ubicacion'] ?? '',
                    'porcentaje' => (float) $est['ultima_lectura']['porcentaje'],
                    'estado' => $est['ultima_lectura']['estado'] ?? 'Sin datos',
                ];
            }
        }

        if (empty($conLectura)) {
            return null;
        }

        // Pregunta por menor porcentaje / más baja / menos combustible
        $pideMinimo = str_contains($pregunta, 'bajo')
            || str_contains($pregunta, 'baja')
            || str_contains($pregunta, 'menor')
            || str_contains($pregunta, 'menos')
            || str_contains($pregunta, 'agotad')
            || str_contains($pregunta, 'critico')
            || str_contains($pregunta, 'crítico');

        if ($pideMinimo) {
            usort($conLectura, fn($a, $b) => $a['porcentaje'] <=> $b['porcentaje']);
            $menor = $conLectura[0];
            $ub = $menor['ubicacion'] ? " ({$menor['ubicacion']})" : '';
            return "La estación con menor combustible es {$menor['nombre']}{$ub} con {$menor['porcentaje']}% disponible (estado: {$menor['estado']}).";
        }

        // Pregunta por mayor porcentaje / más alta / más combustible
        $pideMaximo = str_contains($pregunta, 'alto')
            || str_contains($pregunta, 'alta')
            || str_contains($pregunta, 'mayor')
            || str_contains($pregunta, 'mas combustible')
            || str_contains($pregunta, 'más combustible')
            || str_contains($pregunta, 'lleno');

        if ($pideMaximo) {
            usort($conLectura, fn($a, $b) => $b['porcentaje'] <=> $a['porcentaje']);
            $mayor = $conLectura[0];
            $ub = $mayor['ubicacion'] ? " ({$mayor['ubicacion']})" : '';
            return "La estación con mayor combustible es {$mayor['nombre']}{$ub} con {$mayor['porcentaje']}% disponible (estado: {$mayor['estado']}).";
        }

        // Pregunta por estaciones disponibles / con combustible
        $pideDisponibles = str_contains($pregunta, 'disponible')
            || str_contains($pregunta, 'tiene combustible')
            || str_contains($pregunta, 'hay combustible')
            || str_contains($pregunta, 'cuales tienen')
            || str_contains($pregunta, 'cuáles tienen');

        if ($pideDisponibles) {
            $disponibles = array_filter($conLectura, fn($item) => $item['porcentaje'] > 0 && mb_strtolower($item['estado'], 'UTF-8') !== 'crítico');
            if (empty($disponibles)) {
                return "Actualmente ninguna estación figura como disponible con stock normal.";
            }
            $partes = array_map(fn($item) => "{$item['nombre']} ({$item['porcentaje']}% - {$item['estado']})", $disponibles);
            return "Estaciones disponibles: " . implode(', ', $partes) . ".";
        }

        return null;
    }

    private function respuestaRespaldo(string $pregunta, array $estaciones): string
    {
        if (
            str_contains($pregunta, 'hola') ||
            str_contains($pregunta, 'buenas') ||
            str_contains($pregunta, 'xd') ||
            str_contains($pregunta, 'quien eres') ||
            str_contains($pregunta, 'quién eres') ||
            str_contains($pregunta, 'como me llamo') ||
            str_contains($pregunta, 'cómo me llamo')
        ) {
            return "Soy el asistente de consulta de combustible. Puedo indicarte qué estación tiene menor o mayor porcentaje, cuáles están disponibles o mostrarte el estado actual.";
        }

        $lineas = [];
        foreach ($estaciones as $est) {
            $nombre = $est['nombre'] ?? 'Estación';
            $lectura = $est['ultima_lectura'] ?? null;
            $porcentaje = $lectura['porcentaje'] ?? 'N/D';
            $estado = $lectura['estado'] ?? 'Sin datos';
            $lineas[] = "• {$nombre}: {$porcentaje}% disponible ({$estado})";
        }

        return "Estado actual de las estaciones:\n" . implode("\n", $lineas);
    }
}