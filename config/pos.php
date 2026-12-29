<?php

return [
    /*
     * Printing to the 80 mm thermal printer and A4 from the browser. Off while billing is done
     * on phones: bills are downloaded as PDFs instead. Set POS_PRINTING=true to turn it back on.
     */
    'printing' => (bool) env('POS_PRINTING', false),
];
