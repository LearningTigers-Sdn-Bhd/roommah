<?php

declare(strict_types=1);

namespace App\Http\Requests\Reports;

/**
 * The input of a layout preview: the dates, the orientation and the unsaved column list. It shares the layout rules
 * and the date rules, and the server reads the rows again.
 */
class PreviewReportLayoutRequest extends UpdateReportLayoutRequest {}
