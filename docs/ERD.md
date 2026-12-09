# Sơ đồ ERD

Sơ đồ diagrams.net có thể chỉnh sửa: [ERD_CoSoDuLieu_PCCC_LongSon.drawio](../ERD_CoSoDuLieu_PCCC_LongSon.drawio). Bản PlantUML ngang: [ERD-PlantUML.puml](ERD-PlantUML.puml). Mô hình phản ánh schema MySQL trong `database/schema.sql`; các bảng dùng InnoDB và `utf8mb4`. `contacts`, `quote_requests`, `articles`, `banners`, `settings`, `bank_accounts` và `social_channels` là các bảng độc lập; `chat_messages.user_id` liên kết logic tới `users.id` nhưng không đặt khóa ngoại cứng.

```mermaid
erDiagram
  users ||--o{ carts : owns
  users ||--o{ orders : places
  coupons o|--o{ orders : discounts
  users ||--o{ reviews : writes
  users ||--o{ addresses : has
  users o|--o{ chat_messages : sends
  categories o|--o{ products : groups
  brands o|--o{ products : labels
  products ||--|| prices : priced
  products ||--|| inventory : stocked
  prices ||--o{ price_history : has
  prices ||--o{ promo_price_history : has
  inventory ||--o{ stock_history : has
  users o|--o{ price_history : changes
  users o|--o{ promo_price_history : changes
  users o|--o{ stock_history : changes
  products ||--o{ product_images : has
  carts ||--o{ cart_items : contains
  products ||--o{ cart_items : selected
  orders ||--o{ order_items : contains
  products o|--o{ order_items : referenced
  products ||--o{ reviews : receives
  products o|--o{ chatbot_faqs : recommends

  users {
    int id PK
    text name
    text email UK
    text phone
    text password
    text role
    text status
    datetime created_at
  }
  categories {
    int id PK
    text name UK
    text slug UK
    text description
    datetime created_at
  }
  brands {
    int id PK
    text name UK
    datetime created_at
  }
  products {
    int id PK
    int category_id FK
    int brand_id FK
    text name
    text sku UK
    text description
    text specifications
    text origin
    text image
    int is_featured
    int is_active
    datetime created_at
  }
  product_images {
    int id PK
    int product_id FK
    text image
    datetime created_at
  }
  carts {
    int id PK
    int user_id FK nullable
    text session_id
    datetime created_at
  }
  cart_items {
    int id PK
    int cart_id FK
    int product_id FK
    int quantity
    datetime created_at
  }
  coupons {
    int id PK
    text code UK
    text discount_type
    bigint value
    bigint min_order
    date expires_at
    int usage_limit
    int used_count
    datetime created_at
  }
  prices {
    int id PK
    int product_id FK UK
    bigint price
    bigint sale_price nullable
    datetime updated_at
  }
  inventory {
    int id PK
    int product_id FK UK
    int quantity
    datetime updated_at
  }
  price_history {
    int id PK
    int price_id FK
    bigint old_price
    bigint new_price
    int changed_by FK nullable
    datetime changed_at
  }
  promo_price_history {
    int id PK
    int price_id FK
    bigint old_sale_price nullable
    bigint new_sale_price nullable
    int changed_by FK nullable
    datetime changed_at
  }
  stock_history {
    int id PK
    int inventory_id FK
    int changed_by FK nullable
    int quantity_change
    datetime changed_at
  }
  orders {
    int id PK
    int user_id FK nullable
    text customer_name
    text phone
    text address
    text note
    text payment_method
    text payment_status
    text status
    bigint subtotal
    bigint discount
    bigint total
    int coupon_id FK nullable
    datetime created_at
  }
  order_items {
    int id PK
    int order_id FK
    int product_id FK nullable
    text product_name
    text product_sku
    text product_image
    bigint price
    int quantity
    datetime created_at
  }
  reviews {
    int id PK
    int user_id FK
    int product_id FK
    int rating
    text content
    int is_approved
    datetime created_at
  }
  addresses {
    int id PK
    int user_id FK
    text recipient
    text phone
    text address
    int is_default
    datetime created_at
  }
  articles {
    int id PK
    text title
    text slug UK
    text excerpt
    text content
    text image
    int is_published
    datetime created_at
  }
  banners {
    int id PK
    text title
    text subtitle
    text image
    text link
    int is_active
    datetime created_at
  }
  social_channels {
    int id PK
    text platform
    text name
    text url
    int click_count
    int is_active
    int sort_order
    datetime created_at
  }
  chatbot_faqs {
    int id PK
    text keywords
    text answer
    int product_id FK nullable
    int is_active
    datetime created_at
  }
  chat_messages {
    int id PK
    text session_id
    int user_id
    text sender
    text message
    datetime created_at
  }
  contacts {
    int id PK
    text name
    text email
    text phone
    text subject
    text message
    int is_resolved
    datetime created_at
  }
  quote_requests {
    int id PK
    text name
    text phone
    text product_interest
    int quantity
    text note
    int is_resolved
    datetime created_at
  }
  settings {
    text key PK
    text value
    datetime created_at
  }
  bank_accounts {
    int id PK
    text bank_name
    text bank_code
    text account_number
    text account_name
    text qr_image
    int is_active
    int is_default
    int sort_order
    int is_demo
    int default_marker generated UNIQUE
    datetime created_at
  }
```

`prices.product_id` và `inventory.product_id` là UNIQUE nên mỗi sản phẩm có một bản giá và một bản tồn kho. `price_history` ghi thay đổi giá niêm yết, `promo_price_history` ghi thay đổi giá khuyến mãi và `stock_history.quantity_change` ghi số lượng tăng/giảm; các bản ghi lịch sử bị xóa theo bản giá/tồn kho tương ứng. Khi user bị xóa, `changed_by` được đặt NULL. Các FK từ `prices` và `inventory` tới sản phẩm dùng `ON DELETE CASCADE`. `orders.user_id` có thể NULL cho đơn khách vãng lai hoặc khi tài khoản bị xóa. `orders.coupon_id` và `chatbot_faqs.product_id` dùng `ON DELETE SET NULL`. `chat_messages.user_id` lưu tùy chọn người dùng đăng nhập nhưng không có khóa ngoại cứng. `order_items.product_id` dùng `ON DELETE SET NULL`; `product_name`, `product_sku`, `product_image` và `price` là bản chụp lúc đặt hàng nên lịch sử vẫn hiển thị sau khi xóa sản phẩm. Giá và tổng tiền dùng `BIGINT`. `carts.session_id` vẫn có trong schema để tương thích nhưng giỏ vãng lai hiện lưu trong PHP session. Tài khoản nhận tiền được quản lý riêng trong `bank_accounts`; cột sinh `default_marker` cùng UNIQUE bảo đảm tối đa một tài khoản mặc định. `is_demo` đánh dấu tài khoản demo. `products.category_id` và `brand_id` đặt NULL khi danh mục/thương hiệu bị xóa; `product_images` và `reviews` bị xóa theo sản phẩm; `cart_items` tham chiếu bắt buộc đến sản phẩm. Mỗi địa chỉ thuộc một user và thao tác đặt mặc định bảo đảm một địa chỉ mặc định trên user. Các bảng độc lập gồm `articles`, `banners`, `contacts`, `quote_requests`, `settings`, `bank_accounts` và `social_channels`.

