<?php

namespace App\Libraries;

use App\Models\Muestra;
class RevisionClinica
{
    public const ANTICUERPOS = 'Anti-VHC';
    public const ARN = 'ARN del VHC';
    public const PERFIL = [
        'ALT (TGP)' => 'u/l',
        'AST (TGO)' => 'u/l',
        'Bilirrubina total' => 'mg/dl',
    ];

    public function hepatitis(Muestra $muestra): ?array
    {
        $pruebas = [self::ANTICUERPOS, self::ARN, ...array_keys(self::PERFIL)];
        if (!in_array($muestra->tipoAnalisis->nombre, $pruebas, true)) {
            return null;
        }

        $resultados = $muestra->orden->muestras()->with(['tipoAnalisis', 'resultado'])
            ->get()->filter(fn ($item) => $item->resultado?->estado === 'Validado')
            ->groupBy(fn ($item) => $item->tipoAnalisis->nombre);
        $lectura = function (string $nombre) use ($resultados): ?string {
            $muestras = $resultados->get($nombre);
            if ($muestras?->count() !== 1) {
                return null;
            }

            return trim(mb_strtolower($muestras->first()->resultado->resultado));
        };

        $anti = $lectura(self::ANTICUERPOS);
        $arn = $lectura(self::ARN);
        $estado = match (true) {
            $arn === 'detectado' => 'ARN del VHC detectable. Indica infección actual.',
            $arn === 'no detectado' => 'ARN del VHC no detectable en esta muestra.',
            $anti === 'reactivo' => 'Anti-VHC reactivo. Revisar si falta realizar o validar una prueba de ARN del VHC.',
            $anti === 'no reactivo' => 'Anti-VHC no reactivo. Si se sospecha exposición reciente, revisar la indicación de ARN del VHC.',
            default => 'Sin resultado específico concluyente en esta orden.',
        };

        return compact('estado');
    }

    public function medicion(?string $valor): ?array
    {
        if (!preg_match('/^([+-]?\d+(?:[.,]\d{1,8})?)\s*([a-zA-Zµμ%][a-zA-Zµμ%\/0-9^]*)?$/u', trim($valor ?? ''), $partes)) {
            return null;
        }

        $numero = (float) str_replace(',', '.', $partes[1]);

        return is_finite($numero) ? [$numero, mb_strtolower($partes[2] ?? '')] : null;
    }
}
