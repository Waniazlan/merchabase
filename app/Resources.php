<?php
declare(strict_types=1);
namespace Merchabase;

final class Resources
{
    // All SQL identifiers originate here, never in client input.
    public const MAP = [
        'staff' => ['STAFF', 'StaffID', [
            'staff_name' => ['StaffName', 'name', 150],
            'staff_phone_number' => ['StaffPhoneNumber', 'text', 30],
            'supervisor_id' => ['SupervisorID', 'id', 0],
        ]],
        'suppliers' => ['SUPPLIER', 'SupplierID', [
            'supplier_name' => ['SupplierName', 'name', 150],
            'supplier_phone_number' => ['SupplierPhoneNumber', 'text', 30],
            'supplier_address' => ['SupplierAddress', 'text', 500],
        ]],
        'products' => ['PRODUCT', 'ProductID', [
            'product_name' => ['ProductName', 'name', 150],
            'product_price' => ['ProductPrice', 'decimal', 0],
        ]],
        'catalogue' => ['PRODUCT_SUPPLIER', 'ProductSupplierID', [
            'product_id' => ['ProductID', 'id', 0],
            'supplier_id' => ['SupplierID', 'id', 0],
            'supplier_cost' => ['SupplierCost', 'decimal', 0],
        ]],
    ];
}
