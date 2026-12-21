<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Tests\Bootstrap;

use MyParcelNL\Pdk\Audit\Collection\AuditCollection;
use MyParcelNL\Pdk\Audit\Contract\PdkAuditRepositoryInterface;
use MyParcelNL\Pdk\Audit\Model\Audit;

class MockPdkAuditRepository implements PdkAuditRepositoryInterface
{
    /**
     * @var \MyParcelNL\Pdk\Audit\Collection\AuditCollection
     */
    private $audits;

    public function __construct()
    {
        $this->audits = new AuditCollection();
    }

    /**
     * @return \MyParcelNL\Pdk\Audit\Collection\AuditCollection
     */
    public function all(): AuditCollection
    {
        return $this->audits;
    }

    /**
     * @param  \MyParcelNL\Pdk\Audit\Model\Audit $audit
     *
     * @return void
     */
    public function store(Audit $audit): void
    {
        $this->audits->push($audit);
    }
}
