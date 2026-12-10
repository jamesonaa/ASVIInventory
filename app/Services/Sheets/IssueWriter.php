<?php

namespace App\Services\Sheets;

/**
 * Takes delivered stock out on the Google Sheet "Issued" tab (the master copy of stock).
 */
interface IssueWriter
{
    /**
     * @param  list<array{date:string,item_label:string,quantity:float,project:string,reference:string,issued_to:string,remarks:?string}>  $rows
     * @return string the A1 range written, e.g. "Issued!A12:I14"
     */
    public function append(array $rows): string;
}
