<?php

namespace Tests\Unit;

use App\Models\CrmRecord;
use Tests\TestCase;

/** A case's kind comes from its reference: MLD… = medical, RX… = rehab, DX… = diagnostic. */
class CaseKindTest extends TestCase
{
    public function test_kind_from_reference(): void
    {
        $this->assertSame('medical', CrmRecord::caseKind('MLD250278'));
        $this->assertSame('rehab', CrmRecord::caseKind('RX0007'));
        $this->assertSame('diagnostic', CrmRecord::caseKind('DX1002'));
        $this->assertSame('medical', CrmRecord::caseKind('mld260141'));
        $this->assertSame('rehab', CrmRecord::caseKind(' rx0001'));
    }

    public function test_other_references_have_no_kind(): void
    {
        $this->assertNull(CrmRecord::caseKind(null));
        $this->assertNull(CrmRecord::caseKind(''));
        $this->assertNull(CrmRecord::caseKind('Placeat et vel dolo'));
        $this->assertNull(CrmRecord::caseKind('INV-MLD250271'));
    }

    public function test_record_kind_uses_its_reference(): void
    {
        $this->assertSame('rehab', (new CrmRecord(['module' => 'cases', 'reference' => 'RX0003']))->kind());
        $this->assertNull((new CrmRecord(['module' => 'cases']))->kind());
    }
}
