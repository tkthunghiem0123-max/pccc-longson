# Hướng dẫn bảo vệ đồ án và vận hành thanh toán

## Quản lý tài khoản nhận chuyển khoản

1. Đăng nhập tại `/admin/login`, mở **Cài đặt chung** ở `/admin/settings`.
2. Thêm tài khoản ngân hàng, nhập tên ngân hàng, mã ngân hàng nếu có, số tài khoản 6–20 chữ số và tên chủ tài khoản 5–50 ký tự.
3. Có thể tải QR JPG, PNG hoặc WebP tối đa 3 MB. Máy chủ kiểm tra MIME và chữ ký tệp, sau đó đặt tên ngẫu nhiên. Nếu không có ảnh tải lên nhưng có mã ngân hàng, website tạo QR VietQR; nếu thiếu cả hai, khách vẫn xem được thông tin bằng chữ.
4. Chỉ tài khoản đang hoạt động mới hiển thị cho khách. Tài khoản mặc định được xếp đầu. Hệ thống không cho tắt hoặc xóa tài khoản hoạt động cuối cùng; tài khoản mặc định cần được chuyển sang tài khoản hoạt động khác trước khi xóa.
5. Khi sửa mà không chọn ảnh mới, ảnh QR cũ được giữ lại. Khi thay ảnh hoặc xóa tài khoản, tệp ảnh cũ được dọn khỏi thư mục tải lên.
6. Tài khoản khởi tạo được đánh dấu demo. Hãy thay thông tin demo bằng tài khoản do cửa hàng kiểm soát trước khi nhận tiền thật.

## Quy trình chuyển khoản

- Khối chuyển khoản chỉ xuất hiện với đơn có phương thức `transfer` và trạng thái thanh toán `unpaid`.
- Nội dung chuyển khoản có dạng `PCCC<mã đơn>`; số tiền lấy trực tiếp từ `orders.total`.
- Ảnh QR tải lên được ưu tiên. Nếu không có ảnh nhưng có mã ngân hàng, website tạo QR VietQR. QR có thể không tự điền số tiền và nội dung, vì vậy khách cần đối chiếu thông tin chữ.
- QR không chứng minh tiền đã vào tài khoản. Admin đối soát giao dịch rồi mới bấm **Xác nhận đã thanh toán** trong chi tiết đơn. Đơn đang chờ xác nhận sẽ chuyển sang `confirmed`.
- Đơn COD được đánh dấu `paid` khi admin chuyển trạng thái đơn sang `completed`.

## Ẩn và xóa sản phẩm

- **Ẩn** cập nhật `is_active=0`: khách không nhìn thấy sản phẩm để mua, còn admin vẫn có thể tìm, sửa hoặc bật bán lại.
- **Xóa hẳn** xóa sản phẩm cùng các mục giỏ hàng, ảnh phụ và đánh giá trong cùng transaction. Thao tác vẫn được phép khi sản phẩm từng có trong đơn.
- Khi xóa sản phẩm, khóa ngoại đặt `order_items.product_id` thành NULL. Bản chụp `product_name`, `product_sku`, `product_image` và `price` trong từng dòng đơn được giữ lại để khách và admin tiếp tục xem lịch sử. Báo cáo bán chạy nhóm theo tên sản phẩm đã lưu trong đơn.
- Sau khi transaction xóa thành công, ảnh tải lên chỉ bị xóa nếu không còn sản phẩm nào dùng ảnh đó. Thao tác cần admin xác nhận và không có chức năng khôi phục.

## Bảo vệ vận hành

- Mọi thao tác POST kiểm tra CSRF token; truy vấn dữ liệu dùng PDO và tham số, đầu ra HTML được escape.
- Vai trò được kiểm tra ở máy chủ. Khách và admin đăng nhập ở hai cổng với tên session/cookie riêng.
- Thay mật khẩu mẫu, giới hạn tài khoản admin, cập nhật thông tin kết nối trong `config/config.php`, bật HTTPS khi đưa website ra Internet.
- Sao lưu MySQL cùng `public/uploads/`. Tệp cơ sở dữ liệu hoặc dữ liệu xuất có thể chứa thông tin cá nhân nên cần giới hạn quyền truy cập.
- Website không tích hợp cổng thanh toán, email khôi phục mật khẩu hay xác minh tự động với ngân hàng. Phần chuyển khoản cần admin đối soát thủ công.

## 20 câu hỏi giảng viên có thể hỏi

### 1. Vì sao chọn PHP thuần và MySQL?

PHP thuần phù hợp yêu cầu đồ án, dễ triển khai trên XAMPP và không cần framework. MySQL lưu dữ liệu quan hệ, hỗ trợ khóa ngoại và transaction.

### 2. Vì sao dùng PDO?

PDO cung cấp API thống nhất để kết nối MySQL và hỗ trợ prepared statement. Dự án dùng câu lệnh có tham số để tách dữ liệu đầu vào khỏi câu SQL.

### 3. Vì sao dùng một `index.php` làm front controller?

URL ứng dụng được rewrite về một điểm vào, tại đó hệ thống khởi tạo session, kiểm tra CSRF, kết nối cơ sở dữ liệu và chuyển request đến nhóm route tương ứng. Cách này gom xử lý chung mà vẫn chia chức năng theo file.

### 4. Mật khẩu được lưu như thế nào?

Mật khẩu mới được băm bằng `password_hash()`; đăng nhập và đổi mật khẩu dùng `password_verify()`. Cơ sở dữ liệu không lưu mật khẩu dạng rõ.

### 5. Vì sao khách và admin có hai session riêng?

Hai cookie có tên khác nhau và đăng nhập có kiểm tra `role`. Vì vậy trạng thái đăng nhập khách không thể dùng thay cho phiên admin.

### 6. Vì sao có hai cổng đăng nhập?

Khách dùng `/login`, admin dùng `/admin/login`. Cổng admin chỉ chấp nhận tài khoản role `admin`; đăng nhập sai vai trò bị từ chối.

### 7. Luồng đặt hàng diễn ra thế nào?

Máy chủ kiểm tra giỏ, giá, tồn kho, thông tin người nhận và coupon; sau đó trong transaction trừ kho, tạo đơn, lưu các dòng sản phẩm và cập nhật lượt dùng coupon. Nếu một bước thất bại, transaction rollback.

### 8. Transaction giúp gì khi đặt hàng?

Nó giữ các thay đổi liên quan cùng thành công hoặc cùng thất bại. Nhờ vậy không tạo đơn thiếu dòng hàng hoặc trừ kho mà không có đơn tương ứng.

### 9. Làm sao tránh bán vượt tồn kho?

Máy chủ cập nhật `inventory.quantity` có điều kiện `quantity >= quantity_đặt` bên trong transaction và ghi `stock_history` trong cùng transaction. Nếu không đủ hàng, đơn không được ghi và toàn bộ transaction bị hoàn tác.

### 10. SQL Injection được hạn chế ra sao?

Các giá trị tìm kiếm, bộ lọc và dữ liệu form được truyền qua placeholder của PDO. Thành phần SQL động như thứ tự sắp xếp chỉ chọn từ danh sách cố định trong code.

### 11. XSS được hạn chế ra sao?

Giá trị động được escape bằng `htmlspecialchars` thông qua hàm `e()` trước khi đưa vào HTML. Nội dung bài viết cũng hiển thị dạng văn bản đã escape.

### 12. CSRF là gì và website xử lý thế nào?

CSRF là việc dụ trình duyệt đã đăng nhập gửi yêu cầu thay đổi dữ liệu ngoài ý muốn. Mọi POST kiểm tra token gắn với session; request thêm giỏ hàng bằng fetch gửi token qua header.

### 13. Khách chưa đăng nhập có đặt hàng được không?

Có. Giỏ và mã đơn khách vãng lai được lưu trong session. Khi khách đăng ký hoặc đăng nhập, hệ thống gộp giỏ và gắn các đơn guest đã tạo với tài khoản.

### 14. Vì sao đơn lưu `product_name`, SKU, ảnh và giá?

Đó là bản chụp sản phẩm tại thời điểm mua. Giá và thông tin đơn cũ không bị thay đổi khi admin sửa sản phẩm hoặc xóa sản phẩm khỏi danh mục.

### 15. Xóa sản phẩm có làm mất lịch sử đơn không?

Không. Khóa ngoại đặt `order_items.product_id` thành NULL, còn các cột bản chụp giữ nguyên. Do đó khách và admin vẫn xem tên, SKU, ảnh, giá và số lượng trên đơn.

### 16. QR chuyển khoản có tự xác nhận thanh toán không?

Không. QR chỉ mã hóa thông tin chuyển khoản và có thể không tự điền đủ nội dung. Admin phải đối soát giao dịch rồi xác nhận thủ công để tránh ghi nhận nhầm.

### 17. Làm sao bảo đảm chỉ có một tài khoản ngân hàng mặc định?

Schema có cột sinh `default_marker`: giá trị 1 với tài khoản mặc định và NULL với tài khoản khác. UNIQUE trên cột đó ngăn hai tài khoản cùng mặc định; route đồng thời xử lý trong transaction.

### 18. Ảnh sản phẩm và QR được kiểm tra thế nào?

Máy chủ giới hạn dung lượng, kiểm tra MIME và chữ ký ảnh; ảnh được lưu với tên ngẫu nhiên. Ảnh QR tối đa 3 MB, ảnh sản phẩm tối đa 2 MB mỗi ảnh.

### 19. Những tính năng nào nằm ngoài phạm vi hiện tại?

Website không có danh sách yêu thích, quên mật khẩu, sổ địa chỉ có giao diện, trang danh sách bài viết riêng, quản lý thương hiệu độc lập, in hóa đơn, tích hợp ngân hàng hoặc cổng thanh toán thật.

### 20. Hạn chế và hướng phát triển tiếp theo là gì?

Thanh toán chuyển khoản đang cần admin đối soát; phần xác nhận đơn, liên hệ và báo giá chủ yếu thao tác trong quản trị; cài đặt XAMPP mặc định chỉ phù hợp chạy cục bộ. Có thể phát triển tiếp cổng thanh toán, email thông báo, khôi phục mật khẩu, phân quyền chi tiết và sao lưu tự động sau khi có yêu cầu.
