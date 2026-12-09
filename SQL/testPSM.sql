use maseitz;

delete from product_history where product_id in (9001, 9002);
delete from order_items where product_id in (9001, 9002);
delete from orders where customer_id = 901;
delete from shopping_carts where customer_id = 901;

drop trigger if exists trg_product_before_delete;
delete from product where product_id in (9001, 9002);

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

delete from categories where category_id = 90;
delete from customers where customer_id = 901;
delete from employee where employee_id = 901;

call create_employee(901, 'test_emp', 'test_emp@store.com', 'TempPass123!');
select * from employee where employee_id = 901;

call insert_category(90, 'Test Category', 'Category for PSM testing');
select * from categories where category_id = 90;

call insert_product(9001, 90, 'Test Widget', 25.00, 'widget.jpg', 5, 10, 901);
select * from product where product_id = 9001;
select * from product_history where product_id = 9001;

update product set current_price = 30.00 where product_id = 9001;
call log_product_update(9001, 'UPDATE', 25.00, 30.00, null, null, 901, null, null);

call log_product_update(9001, 'UPDATE', null, null, 10, 9, null, 301, 1);
select * from product_history where product_id = 9001;

insert into customers (customer_id, username, password_hash, first_name, last_name, email, shipping_address)
values (901, 'test_cust', sha2('CustPass123!', 256), 'Ivan', 'Ivanov', 'ivan@test.com', '123 College Ave, Houghton, MI');

insert into shopping_carts (customer_id, product_id, quantity)
values (901, 9001, 2);

set @new_order_id = null;
set @oos_prod_id = null;
call checkout(901, @new_order_id, @oos_prod_id);

select @new_order_id as created_order_id, @oos_prod_id as out_of_stock_product;
select * from orders where order_id = @new_order_id;
select * from order_items where order_id = @new_order_id;
select product_id, current_stock from product where product_id = 9001;
select * from product_history where product_id = 9001;
select * from shopping_carts where customer_id = 901;

insert into shopping_carts (customer_id, product_id, quantity)
values (901, 9001, 999);

set @failed_order_id = null;
set @failed_oos_id = null;
call checkout(901, @failed_order_id, @failed_oos_id);

select @failed_order_id as failed_order_id, @failed_oos_id as out_of_stock_product;
select count(*) as total_orders_for_test_cust from orders where customer_id = 901;
select product_id, current_stock from product where product_id = 9001;

insert into product (product_id, category_id, product_name, current_price, image_url, restock_threshold, current_stock, is_discontinued)
values (9002, 90, 'Trigger Test Item', 10.00, 'test.jpg', 2, 5, false);

update product set product_id = 9999 where product_id = 9002;
delete from product where product_id = 9002;