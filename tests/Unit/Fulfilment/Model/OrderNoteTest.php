<?php
/** @noinspection StaticClosureCanBeUsedInspection,PhpUnhandledExceptionInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\Fulfilment\Model;

use MyParcelNL\Pdk\App\Order\Model\PdkOrderNote;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance());

it('creates fulfilment order note from pdk order note', function (array $fulfilmentOrderNote, array $pdkOrderNote) {
    $orderNote = OrderNote::fromPdkOrderNote(new PdkOrderNote($pdkOrderNote));

    expect($orderNote->toArrayWithoutNull())->toEqual($fulfilmentOrderNote);
})->with('pdkOrderNotesToFulfilmentNotes');
