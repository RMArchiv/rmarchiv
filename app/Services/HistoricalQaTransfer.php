<?php

declare(strict_types=1);

namespace App\Services;

use DomainException;
use Illuminate\Support\Facades\DB;

/** Shared narrow mutation contract for the isolated rehearsal and gated DEV operation. */
final class HistoricalQaTransfer
{
    public function __construct(private InternalQaClassification $classification, private HistoricalQaInventory $inventory)
    {
    }

    public function applyLocked(int $owner, array $preview): array
    {
        if (DB::transactionLevel()<1) throw new DomainException('Historical transfer requires an enclosing transaction.');
        foreach (array_keys(HistoricalQaInventory::GAMES) as $id) {
            $this->classification->change($id,true,HistoricalQaInventory::REHEARSAL_REASON);
        }
        foreach (array_keys(HistoricalQaInventory::DEVELOPERS) as $id) {
            $changed=DB::table('developer')->where('id',$id)->where('internal_qa',0)->update(['internal_qa'=>1]);
            if ($changed===1) DB::table('internal_qa_developer_audit')->insert([
                'developer_id'=>$id,'old_value'=>0,'new_value'=>1,'reason'=>HistoricalQaInventory::REHEARSAL_REASON,'created_at'=>now()]);
        }
        $after=$this->inventory->inspect($owner,true);
        if ($after['changes']!==['games'=>0,'developers'=>0]
            || !hash_equals($preview['preserved_digest'],$after['preserved_digest'])) {
            throw new DomainException('Historical transfer did not preserve the inventoried data.');
        }
        return $after;
    }
}
