<?php

namespace App\Libraries;

use Dompdf\Dompdf;
use Dompdf\Options;

class PDFGenerator
{
    public function render(string $html): string
    {
        $options = new Options();
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);

        $pdf = new Dompdf($options);
        $pdf->setPaper('A4');
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->render();

        $canvas = $pdf->getCanvas();
        $font = $pdf->getFontMetrics()->getFont('DejaVu Sans');
        $footer = 'Página {PAGE_NUM} de {PAGE_COUNT}';
        $canvas->page_text(476, $canvas->get_height() - 28, $footer, $font, 8, [0.29, 0.38, 0.44]);

        return $pdf->output();
    }
}
