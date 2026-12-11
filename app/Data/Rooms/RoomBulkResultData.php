<?php

declare(strict_types=1);

namespace App\Data\Rooms;

use Spatie\LaravelData\Data;

/**
 * What a bulk room action did: how many rooms changed, and the refusal for each room it left.
 */
final class RoomBulkResultData extends Data
{
    /**
     * @param  list<string>  $refused  One message per refused room, for example "Room 301 is archived.".
     */
    public function __construct(
        public int $done,
        public array $refused,
    ) {}

    /**
     * The toast for a bulk action: the count, then at most three refusals and "and N more.".
     * A partial run is info, nothing done with refusals is an error, nothing done without them
     * is info too.
     *
     * @return array{type: string, message: string}
     */
    public function toast(string $verb, bool $countBlocks = false): array
    {
        $message = trans_choice(
            $countBlocks
                ? '{0} No blocks :verb.|{1} :count block :verb.|[2,*] :count blocks :verb.'
                : '{0} No rooms :verb.|{1} :count room :verb.|[2,*] :count rooms :verb.',
            $this->done,
            ['count' => $this->done, 'verb' => $verb],
        );

        if ($this->refused !== []) {
            $message .= ' '.implode(' ', array_slice($this->refused, 0, 3));

            $more = count($this->refused) - 3;

            if ($more > 0) {
                $message .= ' '.__('and :count more.', ['count' => $more]);
            }
        }

        return [
            'type' => $this->refused === [] ? ($this->done === 0 ? 'info' : 'success') : ($this->done === 0 ? 'error' : 'info'),
            'message' => $message,
        ];
    }
}
