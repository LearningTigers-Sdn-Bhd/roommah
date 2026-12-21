<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Models\Property\Property;
use App\Services\Reports\NightAuditPacket;
use Symfony\Component\HttpFoundation\Response;

final class NightAuditPacketController extends Controller
{
    public function __invoke(Property $property, string $date, NightAuditPacket $packet): Response
    {
        return $packet->make($property, $packet->audit($property, $date))->stream('night-audit-'.$date.'.pdf');
    }
}
