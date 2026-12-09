use maseitz;

delete from product_history;
delete from order_items;
delete from orders;
delete from shopping_carts;

drop trigger if exists trg_product_before_delete;
delete from product;

DELIMITER //
create trigger trg_product_before_delete
before delete on product
for each row
begin
    if coalesce(@reset_sample_data, 0) <> 1 then
        signal sqlstate '45000' set message_text = 'Products cannot be deleted';
    end if;
end //
DELIMITER ;

delete from categories;
delete from customers;
delete from employee;

insert into employee (employee_id, username, email, password, password_reset) values
(101, 'jdoe', 'jdoe@store.com', sha2('secret123', 256), false),
(102, 'asmith', 'asmith@store.com', sha2('temp2026', 256), true);

insert into categories (category_id, category_name, description) values
(1, 'Electronics', 'Gadgets and other computer accessories'),
(2, 'Grocery', 'Fresh produce and pantry food items'),
(3, 'Apparel', 'Clothing and sportswear'),
(4, 'Kitchen', 'Cookware and kitchen tools');

insert into product (product_id, category_id, product_name, current_price, image_url, restock_threshold, current_stock, is_discontinued) values
(1, 1, 'Mouse', 28.00, 'mouse.jpg', 5, 1, false),
(2, 1, 'Hub', 35.00, 'hub.jpg', 5, 1, false),
(3, 1, 'Keyboard', 80.00, 'keyboard.jpg', 4, 5, false),
(4, 2, 'Oranges', 6.00, 'oranges.jpg', 10, 12, false),
(5, 2, 'Coffee', 12.00, 'coffee.jpg', 5, 8, false),
(6, 3, 'Shirt', 20.00, 'shirt.jpg', 5, 7, false),
(7, 3, 'Hat', 15.00, 'hat.jpg', 5, 6, false),
(8, 4, 'Pot', 40.00, 'pot.jpg', 4, 5, false),
(9, 4, 'Knife', 50.00, 'knife.jpg', 3, 5, false),
(10, 4, 'Pan', 30.00, 'pan.jpg', 4, 0, true);

insert into customers (customer_id, username, password_hash, first_name, last_name, email, shipping_address) values
(301, 'bear', sha2('bearpass', 256), 'Dan', 'Smith', 'bear@example.com', '100 Campus Dr, Houghton, MI'),
(302, 'kdot', sha2('kdotpass', 256), 'Kendrick', 'Taylor', 'kdot@example.com', '450 Huron St, Port Huron, MI'),
(303, 'sconner', sha2('sconnerpass', 256), 'Sarah', 'Conner', 'sconner@example.com', '780 Woodward Ave, Detroit, MI');

insert into shopping_carts (customer_id, product_id, quantity) values
(301, 4, 2),
(302, 7, 1);

insert into orders (order_id, customer_id, order_date, order_status, total_dollars) values
(1, 301, '2026-09-02 10:00:00', 'delivered', 45.00),
(2, 302, '2026-09-10 11:30:00', 'delivered', 25.00),
(3, 303, '2026-09-16 14:15:00', 'delivered', 15.00),
(4, 301, '2026-09-24 09:45:00', 'delivered', 55.00),
(5, 302, '2026-09-28 16:20:00', 'cancelled', 58.00),
(6, 303, '2026-10-04 12:00:00', 'delivered', 40.00),
(7, 301, '2026-10-12 15:10:00', 'delivered', 60.00),
(8, 302, '2026-10-18 17:05:00', 'shipped', 70.00),
(9, 303, '2026-10-23 13:40:00', 'processing', 86.00),
(10, 301, '2026-10-28 18:00:00', 'processing', 24.00);

insert into order_items (order_id, product_id, item_seq, quantity, price) values
(1, 1, 1, 1, 25.00),
(1, 6, 2, 1, 20.00),
(2, 1, 1, 1, 25.00),
(3, 7, 1, 1, 15.00),
(4, 4, 1, 3, 5.00),
(4, 8, 2, 1, 40.00),
(5, 1, 1, 1, 28.00),
(5, 2, 2, 1, 30.00),
(6, 8, 1, 1, 40.00),
(7, 6, 1, 3, 20.00),
(8, 2, 1, 2, 35.00),
(9, 3, 1, 1, 80.00),
(9, 4, 2, 1, 6.00),
(10, 5, 1, 2, 12.00);

insert into product_history (history_id, product_id, seq_no, change_time, action, old_price, new_price, old_stock, new_stock, emp_id, cust_id, order_id) values
(1, 1, 1, '2026-09-02 10:00:00', 'UPDATE', null, null, 3, 2, null, 301, 1),
(2, 6, 1, '2026-09-02 10:00:00', 'UPDATE', null, null, 10, 9, null, 301, 1),
(3, 1, 2, '2026-09-10 11:30:00', 'UPDATE', null, null, 2, 1, null, 302, 2),
(4, 1, 3, '2026-09-12 09:00:00', 'UPDATE', 25.00, 28.00, null, null, 101, null, null),
(5, 7, 1, '2026-09-16 14:15:00', 'UPDATE', null, null, 7, 6, null, 303, 3),
(6, 4, 1, '2026-09-20 09:00:00', 'UPDATE', 4.00, 5.00, null, null, 101, null, null),
(7, 4, 2, '2026-09-24 09:45:00', 'UPDATE', null, null, 16, 13, null, 301, 4),
(8, 8, 1, '2026-09-24 09:45:00', 'UPDATE', null, null, 7, 6, null, 301, 4),
(9, 1, 4, '2026-09-28 16:20:00', 'UPDATE', null, null, 1, 0, null, 302, 5),
(10, 2, 1, '2026-09-28 16:20:00', 'UPDATE', null, null, 3, 2, null, 302, 5),
(11, 1, 5, '2026-09-29 10:00:00', 'UPDATE', null, null, 0, 1, null, 302, 5),
(12, 2, 2, '2026-09-29 10:00:00', 'UPDATE', null, null, 2, 3, null, 302, 5),
(13, 8, 2, '2026-10-04 12:00:00', 'UPDATE', null, null, 6, 5, null, 303, 6),
(14, 5, 1, '2026-10-08 09:00:00', 'UPDATE', null, null, 5, 10, 101, null, null),
(15, 6, 2, '2026-10-12 15:10:00', 'UPDATE', null, null, 9, 6, null, 301, 7),
(16, 2, 3, '2026-10-15 09:00:00', 'UPDATE', 30.00, 35.00, null, null, 101, null, null),
(17, 2, 4, '2026-10-18 17:05:00', 'UPDATE', null, null, 3, 1, null, 302, 8),
(18, 4, 3, '2026-10-20 09:00:00', 'UPDATE', 5.00, 6.00, null, null, 101, null, null),
(19, 3, 1, '2026-10-23 13:40:00', 'UPDATE', null, null, 6, 5, null, 303, 9),
(20, 4, 4, '2026-10-23 13:40:00', 'UPDATE', null, null, 13, 12, null, 303, 9),
(21, 5, 2, '2026-10-28 18:00:00', 'UPDATE', null, null, 10, 8, null, 301, 10);

select * from employee;
select * from categories;
select * from product;
select * from customers;
select * from shopping_carts;
select * from orders;
select * from order_items;
select * from product_history;