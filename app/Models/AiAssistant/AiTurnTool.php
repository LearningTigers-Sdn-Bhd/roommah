<?php

declare(strict_types=1);

namespace App\Models\AiAssistant;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['tool', 'succeeded'])]
final class AiTurnTool extends Model
{
    public $timestamps = false;
}
