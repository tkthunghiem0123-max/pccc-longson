# Danh sách use case

Sơ đồ tổng quan: [Use Case PlantUML](use-case-diagram.puml) và [bản diagrams.net có thể chỉnh sửa](../UseCase_PCCC_LongSon.drawio).

## Khách truy cập

| Use case | Mô tả | Đường dẫn |
|---|---|---|
| Xem trang chủ | Banner, danh mục, sản phẩm nổi bật và bài viết mới | `GET /` |
| Tìm/lọc sản phẩm | Tìm theo tên/SKU/mô tả, lọc giá/thương hiệu, sắp xếp và phân trang | `GET /products`, `GET /category/{slug}` |
| Xem sản phẩm | Xem giá, tồn kho, ảnh, thông số và đánh giá đã duyệt | `GET /product/{sku}` |
| Đọc bài viết | Mở bài viết đã đăng bằng slug | `GET /article/{slug}` |
| Gửi liên hệ/yêu cầu báo giá | Gửi biểu mẫu và lưu vào cơ sở dữ liệu | `GET/POST /contact`, `GET/POST /quote` |
| Đọc thông tin cửa hàng | Giới thiệu, bảo hành, đổi trả, cách mua | `/about`, `/policy/warranty`, `/policy/returns`, `/policy/how-to-buy` |
| Xem kênh truyền thông | Mở kênh Facebook, TikTok, Zalo, YouTube đang bật | Footer/trang chủ, `GET /go/channel/{id}` |
| Chat với chatbot | Hỏi đáp theo từ khóa và để lại số điện thoại khi cần nhân viên hỗ trợ | `POST /chatbot/message`, `POST /chatbot/leave-contact` |

## Khách hàng và khách vãng lai

Khách vãng lai không cần đăng nhập để mua hàng. Khi đăng ký/đăng nhập sau đó, đơn khách vãng lai trong session được gán cho tài khoản.

| Use case | Mô tả | Đường dẫn |
|---|---|---|
| Đăng ký/đăng nhập khách | Đăng ký, mở session khách; `/auth/*` là alias tương thích | `GET/POST /register`, `GET/POST /login`, `GET/POST /auth/register`, `GET/POST /auth/login` |
| Đăng xuất khách | Hủy session khách | `POST /logout` |
| Cập nhật tài khoản | Sửa hồ sơ hoặc đổi mật khẩu | `GET /account`, `POST /account/profile`, `POST /account/password` |
| Quản lý giỏ | Thêm, sửa số lượng, bỏ mặt hàng; giỏ khách lưu trong session | `GET /cart`, `POST /cart/add`, `/cart/update`, `/cart/remove` |
| Mua ngay | Thêm sản phẩm vào giỏ hiện tại và chuyển đến checkout | `POST /cart/buy-now` |
| Đặt hàng | Nhập thông tin nhận hàng, chọn COD/chuyển khoản; hệ thống kiểm tra và trừ kho trong transaction | `GET/POST /checkout` |
| Áp mã giảm giá | Kiểm tra điều kiện coupon của giỏ hàng | `POST /checkout/coupon` |
| Theo dõi/hủy đơn | Xem đơn thuộc tài khoản hoặc mã đơn guest trong session; chỉ hủy khi đang chờ | `GET /orders`, `GET /orders/{id}`, `GET /orders/{id}/success`, `POST /orders/{id}/cancel` |
| Xem thanh toán chuyển khoản | Xem QR và thông tin tài khoản cho đơn transfer chưa thanh toán | `/orders/{id}`, `/orders/{id}/success` |
| Gửi đánh giá | Khách đã đăng nhập gửi 1–5 sao; đánh giá chờ admin duyệt | `POST /product/{sku}/reviews` |

## Quản trị viên

Điều kiện: đăng nhập qua cổng admin, có `role=admin` và session quản trị riêng. Khách thường vào `/admin` sẽ được chuyển tới `/admin/login`.

| Use case | Mô tả | Đường dẫn |
|---|---|---|
| Đăng nhập/đăng xuất admin | Cổng đăng nhập/session riêng khách hàng | `GET/POST /admin/login`, `POST /admin/logout` |
| Xem dashboard | Đơn hôm nay, đơn chờ, khách, doanh thu hoàn thành, tồn kho thấp và biểu đồ 7 ngày | `GET /admin` |
| Quản lý sản phẩm | Tìm, thêm, sửa, ẩn hoặc xóa hẳn; xóa hẳn vẫn giữ bản chụp trên đơn cũ | `/admin/products`, `/admin/products/new`, `/admin/products/{id}/edit`, `POST /admin/products/{id}/hide`, `POST /admin/products/{id}/delete` |
| Quản lý danh mục | Thêm/sửa; không xóa khi còn sản phẩm | `/admin/categories`, `POST /admin/categories/{id}/delete` |
| Xử lý đơn/thanh toán | Lọc, xem chi tiết, đổi trạng thái, xác nhận chuyển khoản | `/admin/orders`, `/admin/orders/{id}`, `POST /admin/orders/{id}/status`, `POST /admin/orders/{id}/confirm-payment` |
| Quản lý khách | Tìm, xem lịch sử và khóa/mở tài khoản | `/admin/customers`, `/admin/customers/{id}`, `POST /admin/customers/{id}/status` |
| Quản lý coupon/nội dung | Coupon, bài viết, banner | `/admin/coupons`, `/admin/articles`, `/admin/banners` |
| Quản lý kênh truyền thông | Thêm, sửa, bật/tắt và xóa kênh | `/admin/social-channels` |
| Quản lý chatbot | Thêm, sửa, bật/tắt và xóa câu trả lời theo từ khóa | `/admin/chatbot` |
| Xem lịch sử chat | Xem danh sách phiên và nội dung hội thoại | `/admin/chat-history` |
| Kiểm duyệt/yêu cầu | Duyệt hoặc xóa đánh giá; đánh dấu liên hệ và báo giá đã xử lý | `/admin/reviews`, `/admin/contacts`, `/admin/quotes` |
| Báo cáo | Doanh thu theo ngày/tháng, top sản phẩm bán chạy, tải CSV đơn hàng | `/admin/reports`, `/admin/reports/orders.csv` |
| Cài đặt | Thông tin cửa hàng và tài khoản ngân hàng/ảnh QR | `/admin/settings`, `/admin/settings/bank-accounts` |

Các form POST có CSRF token; kiểm tra quyền admin được thực hiện ở phía máy chủ.
