<?php

function customerDatabaseSchema(): array
{
    return [
        'sanpham' => [
            'table' => 'SANPHAM',
            'primary' => ['id_sanpham'],
            'columns' => [
                'id_sanpham' => 'ID_sanPham',
                'tensanpham' => 'tenSanPham',
                'dongia' => 'donGia',
                'soluong' => 'soLuong',
                'id_kieudang' => 'ID_kieuDang',
                'id_mago' => 'ID_maGo',
                'hinhanh' => 'hinhAnh',
                'mota' => 'moTa',
                'isdeleted' => 'isDeleted',
                'trangthai' => 'trangThai',
            ],
        ],
        'loaisp' => [
            'table' => 'LOAISP',
            'primary' => ['id_loaisp'],
            'columns' => [
                'id_loaisp' => 'ID_loaiSP',
                'tenloai' => 'tenLoai',
                'isdeleted' => 'isDeleted',
                'trangthai' => 'trangThai',
            ],
        ],
        'kieudang' => [
            'table' => 'KIEUDANG',
            'primary' => ['id_kieudang'],
            'columns' => [
                'id_kieudang' => 'ID_kieuDang',
                'id_loaisp' => 'ID_loaiSP',
                'tenkieudang' => 'tenKieuDang',
                'isdeleted' => 'isDeleted',
                'trangthai' => 'trangThai',
            ],
        ],
        'loaigo' => [
            'table' => 'LOAIGO',
            'primary' => ['id_mago'],
            'columns' => [
                'id_mago' => 'ID_maGo',
                'tengo' => 'tenGo',
                'isdeleted' => 'isDeleted',
                'trangthai' => 'trangThai',
            ],
        ],
        'chuongtrinhkhuyenmai' => [
            'table' => 'CHUONGTRINHKHUYENMAI',
            'primary' => ['id_mactkm'],
            'columns' => [
                'id_mactkm' => 'ID_maCTKM',
                'tenctkm' => 'tenCTKM',
                'ngaybd' => 'ngayBD',
                'ngaykt' => 'ngayKT',
                'ghichu' => 'ghiChu',
                'isdeleted' => 'isDeleted',
                'trangthai' => 'trangThai',
            ],
        ],
        'khachhang' => [
            'table' => 'KHACHHANG',
            'primary' => ['id_khachhang'],
            'columns' => [
                'id_khachhang' => 'ID_khachHang',
                'hoten' => 'hoTen',
                'sdt' => 'SDT',
                'email' => 'email',
            ],
        ],
        'dangnhap' => [
            'table' => 'DANGNHAP',
            'primary' => ['tendangnhap', 'loaitaikhoan'],
            'columns' => [
                'tendangnhap' => 'tenDangNhap',
                'loaitaikhoan' => 'loaiTaiKhoan',
                'matkhau' => 'matKhau',
                'id_khachhang' => 'ID_khachHang',
                'cccd_nhanvien' => 'CCCD_nhanVien',
                'trangthai' => 'trangThai',
                'ngaytao' => 'ngayTao',
            ],
        ],
        'diachigiaohang' => [
            'table' => 'DIACHIGIAOHANG',
            'primary' => ['id_diachi'],
            'columns' => [
                'id_diachi' => 'ID_diaChi',
                'id_khachhang' => 'ID_khachHang',
                'tinhthanh' => 'tinhThanh',
                'phuongxa' => 'phuongXa',
                'duong' => 'duong',
                'macdinh' => 'macDinh',
            ],
        ],
        'kmtheosanpham' => [
            'table' => 'KMTHEOSANPHAM',
            'primary' => ['id_mactkm', 'id_sanpham'],
            'columns' => [
                'id_mactkm' => 'ID_maCTKM',
                'phantram' => 'phanTram',
                'id_sanpham' => 'ID_sanPham',
                'trangthai' => 'trangThai',
            ],
        ],
        'kmtheovoucher' => [
            'table' => 'KMTHEOVOUCHER',
            'primary' => ['id_voucher'],
            'columns' => [
                'id_voucher' => 'ID_voucher',
                'id_mactkm' => 'ID_maCTKM',
                'phantram' => 'phanTram',
                'soluong' => 'soLuong',
                'soluonghientai' => 'soLuongHienTai',
                'trangthai' => 'trangThai',
            ],
        ],
        'hoadon' => [
            'table' => 'HOADON',
            'primary' => ['id_hoadon'],
            'columns' => [
                'id_hoadon' => 'ID_hoaDon',
                'ngaydat' => 'ngayDat',
                'id_diachigiaohang' => 'ID_diaChiGiaoHang',
                'ngaygiao' => 'ngayGiao',
                'tongtien' => 'tongTien',
                'thanhtien' => 'thanhTien',
                'trangthai' => 'trangThai',
                'cccd_nhanvien' => 'CCCD_nhanVien',
                'id_khachhang' => 'ID_khachHang',
                'id_mactkm' => 'ID_maCTKM',
                'id_voucher' => 'ID_voucher',
            ],
        ],
        'chitiethoadon' => [
            'table' => 'CHITIETHOADON',
            'primary' => ['id_sanpham', 'id_hoadon'],
            'columns' => [
                'id_sanpham' => 'ID_sanPham',
                'id_hoadon' => 'ID_hoaDon',
                'soluong' => 'soLuong',
                'dongia' => 'donGia',
                'thanhtien' => 'thanhTien',
                'id_mactkm' => 'ID_maCTKM',
            ],
        ],
    ];
}

function customerDatabaseConnection(): PDO
{
    static $connection;
    if ($connection instanceof PDO) {
        return $connection;
    }

    $settings = require dirname(__DIR__) . '/config/database.php';
    if (!is_array($settings) || empty($settings['host']) || empty($settings['database']) ||
        !isset($settings['username'], $settings['password'], $settings['port'])) {
        throw new RuntimeException('Thiếu cấu hình kết nối MySQL trong config/database.php.');
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        $settings['host'],
        (int) $settings['port'],
        $settings['database']
    );
    try {
        $connection = new PDO($dsn, $settings['username'], $settings['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::MYSQL_ATTR_FOUND_ROWS => true,
        ]);
    } catch (PDOException $error) {
        throw new RuntimeException(
            'Không thể kết nối MySQL. Kiểm tra cấu hình config/database.php và trạng thái MySQL trong XAMPP.',
            0,
            $error
        );
    }

    return $connection;
}

function customerDatabaseTable(string $name): array
{
    $schema = customerDatabaseSchema();
    $table = strtolower($name);
    if (!isset($schema[$table])) {
        throw new RuntimeException('Bảng dữ liệu không được hỗ trợ.');
    }

    return $schema[$table];
}

function customerDatabaseColumn(array $table, string $name): string
{
    $column = strtolower($name);
    if (!isset($table['columns'][$column])) {
        throw new RuntimeException('Cột dữ liệu không được hỗ trợ: ' . $name);
    }

    return '`' . $table['columns'][$column] . '`';
}

function customerDatabaseSelect(
    PDO $connection,
    array $table,
    array $columns,
    array $filters,
    string $order = '',
    ?int $limit = null
): array {
    $select = [];
    foreach ($columns as $column) {
        $select[] = customerDatabaseColumn($table, $column) . ' AS `' . strtolower($column) . '`';
    }
    $sql = 'SELECT ' . implode(', ', $select) . ' FROM `' . $table['table'] . '`';
    $bindings = [];
    $where = [];
    foreach ($filters as $field => $filter) {
        $column = customerDatabaseColumn($table, $field);
        [$operator, $value] = explode('.', (string) $filter, 2) + ['', ''];
        if ($operator === 'eq' && strtolower($value) === 'null') {
            $where[] = $column . ' IS NULL';
        } elseif ($operator === 'eq' || $operator === 'ilike' || $operator === 'gt') {
            $sqlOperator = $operator === 'gt' ? '>' : ($operator === 'ilike' ? 'LIKE' : '=');
            $where[] = ($operator === 'ilike' ? 'LOWER(' . $column . ')' : $column) .
                ' ' . $sqlOperator . ' ?';
            $bindings[] = $operator === 'ilike' ? strtolower($value) : $value;
        } elseif ($operator === 'in') {
            if (strlen($value) < 2 || $value[0] !== '(' || substr($value, -1) !== ')') {
                throw new RuntimeException('Bộ lọc danh sách không hợp lệ.');
            }
            $list = trim(substr($value, 1, -1));
            $values = $list === '' ? [] : str_getcsv($list, ',', '"', '\\');
            if (!$values) {
                $where[] = '1 = 0';
            } else {
                $where[] = $column . ' IN (' . implode(', ', array_fill(0, count($values), '?')) . ')';
                array_push($bindings, ...$values);
            }
        } else {
            throw new RuntimeException('Bộ lọc dữ liệu không được hỗ trợ.');
        }
    }
    if ($where) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }

    if ($order !== '') {
        $orderBy = [];
        foreach (explode(',', $order) as $entry) {
            $parts = explode('.', trim($entry));
            if (count($parts) !== 2 || !in_array(strtolower($parts[1]), ['asc', 'desc'], true)) {
                throw new RuntimeException('Sắp xếp dữ liệu không hợp lệ.');
            }
            $orderBy[] = customerDatabaseColumn($table, $parts[0]) . ' ' . strtoupper($parts[1]);
        }
        $sql .= ' ORDER BY ' . implode(', ', $orderBy);
    }
    if ($limit !== null) {
        $sql .= ' LIMIT ' . max(0, $limit);
    }

    $statement = $connection->prepare($sql);
    $statement->execute($bindings);

    return $statement->fetchAll();
}

function customerDatabaseRequest(array $config, string $endpoint, array $options = []): array
{
    $path = parse_url($endpoint, PHP_URL_PATH);
    if (!preg_match('~^/([a-zA-Z0-9_]+)$~', (string) $path, $matches)) {
        throw new RuntimeException('Đường dẫn truy vấn cơ sở dữ liệu không hợp lệ.');
    }
    $table = customerDatabaseTable($matches[1]);
    $query = parse_url($endpoint, PHP_URL_QUERY) ?: '';
    parse_str($query, $parameters);
    $filters = [];
    foreach ($parameters as $key => $value) {
        if (!in_array($key, ['select', 'order', 'limit'], true) && is_string($value)) {
            $filters[$key] = $value;
        }
    }
    $connection = $config['pdo'] ?? customerDatabaseConnection();
    if (!$connection instanceof PDO) {
        throw new RuntimeException('Cấu hình kết nối MySQL không hợp lệ.');
    }
    $method = strtoupper($options['method'] ?? 'GET');
    $columns = $parameters['select'] ?? '*';
    $columns = $columns === '*' ? array_keys($table['columns']) : array_map('trim', explode(',', $columns));
    foreach ($columns as $column) {
        customerDatabaseColumn($table, $column);
    }

    if ($method === 'GET') {
        return customerDatabaseSelect(
            $connection,
            $table,
            $columns,
            $filters,
            (string) ($parameters['order'] ?? ''),
            isset($parameters['limit']) && ctype_digit((string) $parameters['limit'])
                ? (int) $parameters['limit']
                : null
        );
    }

    $body = $options['body'] ?? [];
    $rows = isset($body[0]) && is_array($body[0]) ? $body : [$body];
    if ($method === 'POST') {
        foreach ($rows as $index => $row) {
            if (!is_array($row) || !$row) {
                throw new RuntimeException('Dữ liệu cần lưu không hợp lệ.');
            }
            $fields = array_keys($row);
            $insertColumns = array_map(
                static fn($field) => customerDatabaseColumn($table, (string) $field),
                $fields
            );
            $sql = 'INSERT INTO `' . $table['table'] . '` (' . implode(', ', $insertColumns) . ') VALUES (' .
                implode(', ', array_fill(0, count($fields), '?')) . ')';
            $statement = $connection->prepare($sql);
            try {
                $statement->execute(array_values($row));
            } catch (PDOException $error) {
                if ($error->getCode() === '23000') {
                    throw createHttpError(409, 'Dữ liệu đã tồn tại hoặc vi phạm ràng buộc trong database.');
                }
                throw $error;
            }
            if (count($table['primary']) === 1 && !array_key_exists($table['primary'][0], $row) &&
                $connection->lastInsertId()) {
                $row[$table['primary'][0]] = $connection->lastInsertId();
            }
            $rows[$index] = $row;
        }
        if (strpos($options['prefer'] ?? '', 'return=representation') === false) {
            return [];
        }

        $representations = [];
        foreach ($rows as $row) {
            $primaryFilters = [];
            foreach ($table['primary'] as $field) {
                if (!array_key_exists($field, $row)) {
                    throw new RuntimeException('Không thể đọc lại dữ liệu vừa lưu.');
                }
                $primaryFilters[$field] = 'eq.' . $row[$field];
            }
            $representations = array_merge(
                $representations,
                customerDatabaseSelect($connection, $table, $columns, $primaryFilters)
            );
        }

        return $representations;
    }

    if ($method === 'PATCH') {
        $updates = $options['body'] ?? [];
        if (!$updates || !$filters) {
            throw new RuntimeException('Cập nhật dữ liệu cần có nội dung và điều kiện lọc.');
        }
        $returnRepresentation = strpos($options['prefer'] ?? '', 'return=representation') !== false;
        $matchedRows = $returnRepresentation
            ? customerDatabaseSelect(
                $connection,
                $table,
                array_values(array_unique(array_merge($columns, $table['primary']))),
                $filters
            )
            : [];
        $set = [];
        $bindings = [];
        foreach ($updates as $field => $value) {
            $set[] = customerDatabaseColumn($table, (string) $field) . ' = ?';
            $bindings[] = $value;
        }
        $where = [];
        foreach ($filters as $field => $filter) {
            [$operator, $value] = explode('.', (string) $filter, 2) + ['', ''];
            $column = customerDatabaseColumn($table, $field);
            if ($operator === 'eq' && strtolower($value) === 'null') {
                $where[] = $column . ' IS NULL';
            } elseif ($operator === 'eq') {
                $where[] = $column . ' = ?';
                $bindings[] = $value;
            } else {
                throw new RuntimeException('Điều kiện cập nhật dữ liệu không được hỗ trợ.');
            }
        }
        $statement = $connection->prepare(
            'UPDATE `' . $table['table'] . '` SET ' . implode(', ', $set) . ' WHERE ' . implode(' AND ', $where)
        );
        $statement->execute($bindings);
        if (!$returnRepresentation || $statement->rowCount() === 0) {
            return [];
        }

        $representations = [];
        foreach ($matchedRows as $row) {
            $primaryFilters = [];
            foreach ($table['primary'] as $field) {
                $primaryFilters[$field] = 'eq.' . $row[$field];
            }
            $representations = array_merge(
                $representations,
                customerDatabaseSelect($connection, $table, $columns, $primaryFilters)
            );
        }

        return $representations;
    }

    if ($method === 'DELETE') {
        $deleted = strpos($options['prefer'] ?? '', 'return=representation') !== false
            ? customerDatabaseSelect($connection, $table, $columns, $filters)
            : [];
        if (!$filters) {
            throw new RuntimeException('Xóa dữ liệu cần có điều kiện lọc.');
        }
        $where = [];
        $bindings = [];
        foreach ($filters as $field => $filter) {
            [$operator, $value] = explode('.', (string) $filter, 2) + ['', ''];
            if ($operator !== 'eq') {
                throw new RuntimeException('Điều kiện xóa dữ liệu không được hỗ trợ.');
            }
            $column = customerDatabaseColumn($table, $field);
            if (strtolower($value) === 'null') {
                $where[] = $column . ' IS NULL';
            } else {
                $where[] = $column . ' = ?';
                $bindings[] = $value;
            }
        }
        $statement = $connection->prepare(
            'DELETE FROM `' . $table['table'] . '` WHERE ' . implode(' AND ', $where)
        );
        $statement->execute($bindings);

        return $deleted;
    }

    throw new RuntimeException('Phương thức cơ sở dữ liệu không được hỗ trợ.');
}
