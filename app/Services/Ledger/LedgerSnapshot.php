<?php

namespace App\Services\Ledger;

/**
 * The ledger's contents after parsing and validation.
 */
final class LedgerSnapshot
{
    /**
     * @param  array<string, array{code:string,name:string,spec:?string,unit:string,boq_part:?string,category:string,brand:?string,model:?string,supplier:?string,reorder_level:float,active:bool,row:int}>  $items  keyed by Item Code
     * @param  list<string>  $projects
     * @param  list<string>  $units
     * @param  list<string>  $adjustmentReasons
     * @param  list<array{tab:string,row:int,item_code:string,date:string,quantity:float,type:string,is_opening:bool,supplier:?string,project:?string,reference:?string,handled_by:?string,reason:?string,notes:?string}>  $movements
     * @param  array<string, float>|null  $stockOnHand  Item Code => On Hand as the sheet computes it; null when the tab is absent
     * @param  list<array{tab:string,row:int,message:string}>  $errors  rows that were skipped
     */
    public function __construct(
        public readonly array $items,
        public readonly array $projects,
        public readonly array $units,
        public readonly array $adjustmentReasons,
        public readonly array $movements,
        public readonly ?array $stockOnHand,
        public readonly array $errors,
    ) {
    }
}
