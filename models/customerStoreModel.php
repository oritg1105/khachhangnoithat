<?php

require_once __DIR__ . '/../lib/customerPromotions.php';

function loadCustomerStoreCatalog(array $config): array
{
    $tables = [
        'SANPHAM' => 'sanpham?select=id_sanpham,tensanpham,dongia,soluong,id_kieudang,id_mago,hinhanh,mota,trangthai&isdeleted=eq.0&trangthai=eq.1',
        'LOAISP' => 'loaisp?select=id_loaisp,tenloai,trangthai&isdeleted=eq.0&trangthai=eq.1',
        'KIEUDANG' => 'kieudang?select=id_kieudang,id_loaisp,tenkieudang,trangthai&isdeleted=eq.0&trangthai=eq.1',
        'LOAIGO' => 'loaigo?select=id_mago,tengo,trangthai&isdeleted=eq.0&trangthai=eq.1',
    ];
    $data = [];
    foreach ($tables as $name => $endpoint) {
        $data[$name] = customerDatabaseRequest($config, '/' . $endpoint);
    }
    $data['KHUYENMAI_SP'] = (object) getActiveProductDiscounts($config, $data['SANPHAM'] ?: []);

    return $data;
}
