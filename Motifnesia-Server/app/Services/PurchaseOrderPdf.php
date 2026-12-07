<?php

namespace App\Services;

use App\Models\StockProcurement;
use Dompdf\Dompdf;

class PurchaseOrderPdf
{
    public function render(StockProcurement $procurement): string
    {
        $pdf = new Dompdf([
            'isRemoteEnabled' => false,
            'isPhpEnabled' => false,
            'isJavascriptEnabled' => false,
        ]);
        $pdf->loadHtml(view('documents.purchase-order', [
            'procurement' => $procurement,
            'sizes' => StockInventoryService::SIZES,
        ])->render(), 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();

        return $pdf->output();
    }
}
