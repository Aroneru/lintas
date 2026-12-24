<?php

namespace App\Http\Controllers\Travel;

use App\Http\Controllers\Controller;
use App\Support\Csv;
use App\Travel\TravelData;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TravelDataController extends Controller
{
    public function __invoke(TravelData $travel): StreamedResponse
    {
        return response()->streamDownload(
            fn () => Csv::write('php://output', $travel->export()),
            'lintas-waktu-tempuh.csv',
            ['Content-Type' => 'text/csv; charset=UTF-8'],
        );
    }
}
