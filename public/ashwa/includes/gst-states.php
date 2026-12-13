<?php
declare(strict_types=1);

/** Indian states / UTs with GST state codes (first 2 digits of a GSTIN). */
const ASHWA_GST_STATES = [
    ['35', 'Andaman & Nicobar'], ['37', 'Andhra Pradesh'], ['12', 'Arunachal Pradesh'], ['18', 'Assam'], ['10', 'Bihar'],
    ['04', 'Chandigarh'], ['22', 'Chhattisgarh'], ['26', 'Dadra & Nagar Haveli and Daman & Diu'], ['07', 'Delhi'], ['30', 'Goa'],
    ['24', 'Gujarat'], ['06', 'Haryana'], ['02', 'Himachal Pradesh'], ['01', 'Jammu & Kashmir'], ['20', 'Jharkhand'],
    ['29', 'Karnataka'], ['32', 'Kerala'], ['38', 'Ladakh'], ['31', 'Lakshadweep'], ['23', 'Madhya Pradesh'],
    ['27', 'Maharashtra'], ['14', 'Manipur'], ['17', 'Meghalaya'], ['15', 'Mizoram'], ['13', 'Nagaland'],
    ['21', 'Odisha'], ['34', 'Puducherry'], ['03', 'Punjab'], ['08', 'Rajasthan'], ['11', 'Sikkim'],
    ['33', 'Tamil Nadu'], ['36', 'Telangana'], ['16', 'Tripura'], ['09', 'Uttar Pradesh'], ['05', 'Uttarakhand'], ['19', 'West Bengal'],
];

function ashwa_state_name(string $code): string
{
    $code = strtoupper(trim($code));
    foreach (ASHWA_GST_STATES as [$c, $n]) {
        if ($c === $code || strcasecmp($n, $code) === 0) {
            return $n;
        }
    }
    return $code;
}
