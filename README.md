# Woodcraft PHP / XAMPP

## Chạy trên XAMPP

1. Đặt thư mục dự án trong `xampp/htdocs`.
2. Khởi động Apache và MySQL trong XAMPP; bật `pdo_mysql` trong `php.ini` nếu chưa được bật.
3. Kiểm tra cấu hình MySQL trong `config/database.php`. Ứng dụng kết nối database dùng chung `banhangnoithat`; cấu hình mặc định là XAMPP `127.0.0.1:3306`, tài khoản `root` không mật khẩu.
4. Mở `http://localhost/khachhangnoithat/`.

Các trang được PHP phục vụ qua controller trong `controllers/`; giao diện nằm trong `views/`, xử lý dữ liệu PHP trong `models/` và `lib/`. API đăng nhập, tài khoản, danh mục và checkout chạy trong `api/`, kết nối MySQL qua PDO. Khi khách đăng ký, hồ sơ và tài khoản được ghi vào `KHACHHANG` và `DANGNHAP` của `banhangnoithat`; địa chỉ và đơn hàng cũng được lưu trong database này.

JavaScript giao diện và CSS được lưu trong `assets/js/` và `assets/css/`.