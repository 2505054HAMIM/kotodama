CREATE TABLE user_coupons (
    user_coupon_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    campaign_id INT,           -- Reference to which campaign gave this
    
    -- Display Info
    coupon_name VARCHAR(100),   -- e.g., '10% OFF Special' or 'Review 100 Reward'
    coupon_code VARCHAR(50) UNIQUE, -- The code they enter/select
    
    -- Discount Rules
    discount_type ENUM('percentage', 'fixed') DEFAULT 'percentage', 
    discount_value INT NOT NULL, -- 10 (for 10%) or 500 (for ¥500)
    
    -- Usage Limits (The "Business Logic")
    min_spend INT DEFAULT 0,    -- ¥0 means no minimum
    max_discount INT DEFAULT NULL, -- Cap the discount (e.g., max ¥1000 off)
    
    -- Timing
    start_date DATE,            -- When it becomes valid
    expiry_date DATE,           -- When it expires
    
    -- Status
    status ENUM('unused', 'used', 'expired') DEFAULT 'unused',
    used_at DATETIME DEFAULT NULL, -- Track exactly when they bought something
    order_id INT DEFAULT NULL,     -- Link to the order it was used on
    
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_user FOREIGN KEY (user_id) REFERENCES users(user_id),
    -- Links to your Campaigns table
    CONSTRAINT fk_campaign FOREIGN KEY (campaign_id) REFERENCES campaigns(campaign_id),
    -- Links to your Orders table
    CONSTRAINT fk_order FOREIGN KEY (order_id) REFERENCES orders(order_id)
);

INSERT INTO user_coupons (
    user_id, 
    campaign_id, 
    coupon_name, 
    coupon_code, 
    discount_type, 
    discount_value, 
    min_spend, 
    max_discount, 
    start_date, 
    expiry_date, 
    status
) VALUES (
    1,                          -- Change to the logged-in User ID
    3,                          -- Campaign ID 3 (Exchange)
    '10% OFF 特典クーポン',       -- Coupon Name
    'WINTER10-AB12',            -- Unique Code (can be random)
    'percentage',               -- Discount Type
    10,                         -- 10%
    2000,                       -- Must spend at least ¥2,000
    1000,                       -- Max discount capped at ¥1,000
    CURDATE(),                  -- Valid starting today
    DATE_ADD(CURDATE(), INTERVAL 30 DAY), -- Valid for 30 days
    'unused'
);