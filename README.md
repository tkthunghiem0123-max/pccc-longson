# PCCC Long Sơn

Website bán thiết bị phòng cháy chữa cháy, viết bằng PHP 8 thuần và MySQL/MariaDB. Giao diện tiếng Việt sử dụng Bootstrap 5.3.3 và Chart.js qua CDN; giá hiển thị bằng VNĐ.

## Yêu cầu

- XAMPP có Apache, MySQL/MariaDB và PHP 8 trở lên.
- PHP extensions `pdo_mysql`, `fileinfo` và `mbstring` được bật.
- Kết nối Internet khi cần tải Bootstrap, Chart.js và ảnh từ dịch vụ ngoài.

## Cài đặt

1. Chép thư mục dự án vào `C:\xampp\htdocs\pccc-longson` (có thể dùng tên thư mục khác).
2. Mở XAMPP Control Panel và bật **Apache** cùng **MySQL**.
3. Mở `http://localhost/pccc-longson/install.php`.
4. Chọn một trong hai cách nạp dữ liệu:
   - **Nạp dữ liệu mẫu sạch** để cài đặt đồ án mới.
   - **Nạp dữ liệu demo** để nạp bộ dữ liệu có sẵn từ `database/data-demo.sql`.
5. Mở `http://localhost/pccc-longson/`.

Để cập nhật schema trên cơ sở dữ liệu đã có mà vẫn giữ dữ liệu, mở lại `install.php` và chọn **Chỉ tạo schema**. Chế độ này dùng `CREATE TABLE IF NOT EXISTS`, kiểm tra `information_schema` trước khi bổ sung cấu trúc còn thiếu và chạy `database/migrate-price-inventory.php` để chuyển giá/tồn kho cũ sang bảng riêng. Chọn **Nạp dữ liệu mẫu sạch** chỉ khi muốn nạp bộ dữ liệu mẫu toàn hệ thống.

Kết nối cơ sở dữ liệu mặc định đặt trong `config/config.php` (XAMPP thường dùng `127.0.0.1`, tài khoản `root`, mật khẩu trống). Cập nhật cấu hình nếu máy của bạn khác mặc định. Trang cài đặt tạo schema `pccc_longson`; hãy sao lưu cơ sở dữ liệu trước khi nạp lại dữ liệu.

## Tài khoản mẫu

| Vai trò | Email | Mật khẩu | Trang đăng nhập |
|---|---|---|---|
| Quản trị viên | `admin@pccc.vn` | `Admin@123` | `/admin/login` |
| Khách hàng | `khach1@gmail.com` | `123456` | `/login` |
| Khách hàng | `khach2@gmail.com` | `123456` | `/login` |

Đây là tài khoản demo. Hãy đổi mật khẩu trước khi triển khai công khai. Cổng quản trị và khách hàng dùng session riêng.

## Chức năng

- Cửa hàng: trang chủ, danh mục, tìm kiếm/lọc/sắp xếp, chi tiết sản phẩm, đánh giá, bài viết, liên hệ và yêu cầu báo giá.
- Giỏ hàng và đặt hàng: khách vãng lai hoặc khách đã đăng nhập, Mua ngay, coupon, COD và chuyển khoản; đơn hàng lưu bản chụp tên/SKU/ảnh/giá của sản phẩm và mã coupon đã áp dụng.
- Tài khoản khách: hồ sơ, đổi mật khẩu, sổ địa chỉ nhận hàng, lịch sử và hủy đơn đang chờ.
- Quản trị tại `/admin`: dashboard, sản phẩm kèm lịch sử giá/tồn kho, danh mục, đơn hàng, khách hàng, coupon, bài viết, banner, đánh giá, liên hệ, báo giá, báo cáo CSV và cài đặt ngân hàng/QR.
- Marketing: quản lý kênh truyền thông có theo dõi lượt click; chatbot chăm sóc khách hàng trả lời theo từ khóa, tiếp nhận số điện thoại và lưu lịch sử hội thoại.
- Chuyển khoản hiển thị QR và thông tin đối chiếu; admin xác nhận giao dịch sau khi kiểm tra tiền vào tài khoản. Website không kết nối trực tiếp ngân hàng.

## Cấu trúc chính

- `index.php`: front controller và router.
- `config/`, `includes/`, `routes/`: cấu hình, PDO/session/CSRF/dịch vụ và nhóm xử lý PHP.
- `database/schema.sql`, `database/seed.php`, `database/migrate-price-inventory.php`: cấu trúc, dữ liệu mẫu và migration giá/tồn kho.
- `database/data-demo.sql`: gói dữ liệu demo dùng khi cài đặt.
- `views/`: giao diện PHP; các tệp EJS cũ được giữ làm đối chiếu.
- `public/`: CSS, JavaScript, ảnh sản phẩm và ảnh QR.
- `_node_cu/`: bản lưu mã nguồn và dữ liệu gốc, không dùng để chạy website PHP.

## Vận hành và sao lưu

- Khi triển khai qua Internet, bật HTTPS, đặt thông tin kết nối cơ sở dữ liệu phù hợp, đổi mật khẩu mẫu và hạn chế quyền truy cập tài khoản admin.
- Sao lưu cả cơ sở dữ liệu MySQL và thư mục `public/uploads/`; cần giữ cả hai để khôi phục đơn hàng và ảnh.
- Không chia sẻ tệp xuất dữ liệu hoặc bản sao cơ sở dữ liệu vì có thể chứa thông tin khách hàng.
- Sau khi cài đặt, kiểm tra đăng nhập ở `/login` và `/admin/login`, đặt thử đơn COD/chuyển khoản, xác nhận thanh toán và kiểm tra ảnh QR.

## Tài liệu và sơ đồ

- [ERD](docs/ERD.md) · [ERD PlantUML](docs/ERD-PlantUML.puml) · [ERD diagrams.net](ERD_CoSoDuLieu_PCCC_LongSon.drawio)
- [Use case](docs/use-case.md) · [Use case PlantUML](docs/use-case-diagram.puml) · [Use case diagrams.net](UseCase_PCCC_LongSon.drawio)
- [Hướng dẫn bảo vệ](docs/huong-dan-bao-ve.md)
- Các luồng chi tiết: [Tìm kiếm và lọc sản phẩm](docs/sequence-search-filter-products.puml), [xem chi tiết sản phẩm](docs/sequence-view-product-detail.puml), [quản lý sản phẩm](docs/sequence-manage-products-admin.puml), [quản lý danh mục](docs/sequence-manage-categories-admin.puml), [quản lý đơn hàng](docs/sequence-manage-orders-admin.puml), [quản lý khách hàng](docs/sequence-manage-customers-admin.puml), [quản lý mã giảm giá](docs/sequence-manage-coupons-admin.puml), [quản lý banner](docs/sequence-manage-banners-admin.puml), [quản lý đánh giá sản phẩm](docs/sequence-manage-reviews-admin.puml), [quản lý liên hệ khách hàng](docs/sequence-manage-contacts-admin.puml), [quản lý chatbot](docs/sequence-manage-chatbot-admin.puml), [thống kê báo cáo](docs/sequence-statistics-admin.puml), [gửi đánh giá sản phẩm](docs/sequence-submit-product-review.puml), [gửi liên hệ](docs/sequence-send-contact.puml), [chatbot tư vấn](docs/sequence-chat-with-bot.puml), [quản lý giỏ hàng](docs/sequence-manage-cart-customer.puml), [áp dụng mã giảm giá](docs/sequence-apply-coupon-customer.puml), [đặt hàng](docs/sequence-place-order-customer.puml), [hủy đơn hàng](docs/sequence-cancel-order-customer.puml), [đăng ký tài khoản](docs/sequence-register.puml), [đăng nhập khách hàng](docs/sequence-login-customer.puml), [đăng nhập quản trị](docs/sequence-login-admin.puml), [đăng xuất khách hàng](docs/sequence-logout-customer.puml), [đổi mật khẩu](docs/sequence-change-password-customer.puml) và các tệp `docs/sequence-*.puml` khác.
