<?php

namespace App\Services\Sheets;

/**
 * Adds received stock to the Google Sheet "Deliveries" tab (the master copy of stock).
 */
interface DeliveryWriter
{
    /**
     * @param  list<array{date:string,item_label:string,quantity:float,supplier:?string,reference:string,received_by:string,remarks:?string}>  $rows
     * @return string the A1 range written, e.g. "Deliveries!A12:I14"
     */
    public function append(array $rows): string;
}
