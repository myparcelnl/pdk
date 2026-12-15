<?php
/** @noinspection PhpUnhandledExceptionInspection,StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\App\Order\Model;

use MyParcelNL\Pdk\Fulfilment\Model\OrderNote;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance());

it('creates pdk order note from fulfilment note', function (array $fulfilmentOrderNote, array $pdkOrderNote) {
    $fulfilmentNote = PdkOrderNote::fromFulfilmentOrderNote(new OrderNote($fulfilmentOrderNote));

    expect($fulfilmentNote->toArrayWithoutNull())->toEqual($pdkOrderNote);
})->with('pdkOrderNotesToFulfilmentNotes');
