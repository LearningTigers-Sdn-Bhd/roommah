<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reservations;

use App\Enums\Folio\FolioStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reservations\PrintFolioVoucherRequest;
use App\Models\Folio\Folio;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Services\Reservations\FolioVoucher;
use App\Support\SafePdfFactory;
use Symfony\Component\HttpFoundation\Response;

final class ReservationFolioVoucherController extends Controller
{
    public function __construct(
        private FolioVoucher $voucher,
        private SafePdfFactory $pdf,
    ) {}

    public function forFolio(PrintFolioVoucherRequest $request, Property $property, Reservation $reservation, Folio $folio): Response
    {
        abort_if($folio->status === FolioStatus::Voided, 404);

        return $this->render($request, $property, $reservation, (string) $folio->id);
    }

    public function forUnit(PrintFolioVoucherRequest $request, Property $property, Reservation $reservation, ReservationUnit $unit): Response
    {
        abort_if($request->validated('lines', []) !== [], 422, 'Select scheduled rows for a unit without a folio.');

        return $this->render($request, $property, $reservation, 'u'.$unit->id);
    }

    private function render(PrintFolioVoucherRequest $request, Property $property, Reservation $reservation, string $key): Response
    {
        $lines = $request->validated('lines', []);
        $scheduled = $request->validated('scheduled', []);
        abort_if(count($lines) + count($scheduled) > PrintFolioVoucherRequest::MAX_ROWS, 422, 'Select at most 100 rows.');

        $document = $this->voucher->build($property, $reservation, $key, $lines, $scheduled);

        return $this->pdf->fromView('pdf.folio-voucher', $document)->stream('voucher.pdf');
    }
}
