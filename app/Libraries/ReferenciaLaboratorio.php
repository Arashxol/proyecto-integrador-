<?php

namespace App\Libraries;

class ReferenciaLaboratorio
{
    public static function comparar(string $resultado, ?string $referencia): ?string
    {
        $numero = '[+-]?\d+(?:[.,]\d+)?';
        $unidad = '[a-zµμ%][a-zµμ%0-9\/^·-]*';
        if (!preg_match("/^($numero)(?:\s*($unidad))?$/iu", trim($resultado), $medicion)) {
            return null;
        }

        $normalizar = fn ($texto) => str_replace('μ', 'µ', mb_strtolower($texto));
        $coincide = fn ($esperada) => !isset($medicion[2]) || $normalizar($medicion[2]) === $normalizar($esperada);
        $decimal = fn ($texto) => (float) str_replace(',', '.', $texto);
        $valor = $decimal($medicion[1]);
        $referencia = trim($referencia ?? '');

        if (preg_match("/^($numero)\s*(?:[-–—]|a)\s*($numero)(?:\s*($unidad))?$/iu", $referencia, $rango)) {
            $minimo = $decimal($rango[1]);
            $maximo = $decimal($rango[2]);
            if (!$coincide($rango[3] ?? '') || $minimo > $maximo || !is_finite($valor) || !is_finite($minimo) || !is_finite($maximo)) {
                return null;
            }

            return $valor < $minimo ? 'bajo' : ($valor > $maximo ? 'alto' : 'dentro');
        }
        if (!preg_match("/^(<=|>=|<|>|≤|≥|menor a|mayor a|hasta)\s*($numero)(?:\s*($unidad))?$/iu", $referencia, $limite)
            || !$coincide($limite[3] ?? '') || !is_finite($valor) || !is_finite($decimal($limite[2]))) {
            return null;
        }

        $umbral = $decimal($limite[2]);

        return match (mb_strtolower($limite[1])) {
            '<', 'menor a' => $valor >= $umbral ? 'alto' : 'dentro',
            '>', 'mayor a' => $valor <= $umbral ? 'bajo' : 'dentro',
            '>=', '≥' => $valor < $umbral ? 'bajo' : 'dentro',
            default => $valor > $umbral ? 'alto' : 'dentro',
        };
    }
}
