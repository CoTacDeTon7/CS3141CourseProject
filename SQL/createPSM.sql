use maseitz;

drop procedure if exists create_employee;
drop procedure if exists insert_category;
drop procedure if exists insert_product;
drop procedure if exists log_product_update;
drop procedure if exists checkout;

drop trigger if exists trg_product_before_update;
drop trigger if exists trg_product_before_delete;

DELIMITER //

create procedure create_employee(in p_employee_id int, in p_username varchar(50), in p_email varchar(100), in p_temp_password varchar(255))
begin
    insert into employee (employee_id, username, email, password_hash, must_reset_pwd)
    values (p_employee_id, p_username, p_email, sha2(p_temp_password, 256), true);
end //

create procedure insert_category(in p_category_id int, in p_name varchar(100), in p_description text)
begin
    insert into category (category_id, name, description)
    values (p_category_id, p_name, p_description);
end //

create procedure insert_product(in p_product_id int, in p_category_id int, in p_name varchar(100), in p_description text, in p_current_price decimal(10, 2), in p_restock_threshold int, in p_current_stock int, in p_image_url varchar(255), in p_employee_id int)
begin
    declare v_next_seq int;

    insert into product (product_id, category_id, name, description, current_price, restock_threshold, current_stock, image_url, is_discontinued)
    values (p_product_id, p_category_id, p_name, p_description, p_current_price, p_restock_threshold, p_current_stock, p_image_url, false);

    select coalesce(max(seq_no), 0) + 1 into v_next_seq
    from product_history
    where product_id = p_product_id;

    insert into product_history (product_id, seq_no, change_time, action_type, old_price, new_price, old_stock, new_stock, employee_id, order_id)
    values (p_product_id, v_next_seq, now(), 'INSERT', null, p_current_price, null, p_current_stock, p_employee_id, null);
end //

create procedure log_product_update(in p_product_id int, in p_action_type enum('INSERT', 'UPDATE', 'DELETE'), in p_old_price decimal(10, 2), in p_new_price decimal(10, 2), in p_old_stock int, in p_new_stock int, in p_employee_id int, in p_order_id int)
begin
    declare v_next_seq int;

    select coalesce(max(seq_no), 0) + 1 into v_next_seq
    from product_history
    where product_id = p_product_id;

    insert into product_history (product_id, seq_no, change_time, action_type, old_price, new_price, old_stock, new_stock, employee_id, order_id)
    values (p_product_id, v_next_seq, now(), p_action_type, p_old_price, p_new_price, p_old_stock, p_new_stock, p_employee_id, p_order_id);
end //

create trigger trg_product_before_update
before update on product
for each row 
begin
	if new.product_id <> old.product_id then
		signal sqlstate '45000' set message_text = 'The product_id is not allowed to be changed';
	end if;
end //

create trigger trg_product_before_delete
before delete on product
for each row 
begin 
	if coalesce(@reset_sample_data, 0) <> 1 then
        signal sqlstate '45000' set message_text = 'Products cannot be deleted';
    end if;
end //

create procedure checkout(in p_customer_id int, out p_order_id int, out p_out_of_stock_product int)
proc_label: begin
	declare v_done int default 0;
	declare v_prod_id int;
	declare v_qty int;
	declare v_stock int;
	declare v_price decimal(10, 2);
	declare v_disc boolean;
	declare v_seq int default 0;
	declare v_total decimal(10, 2) default 0.00;

	declare cur_cart cursor for 
		select product_id, quantity from cart_contains where customer_id = p_customre_id;
	
	declare continue handler for not found set v_done = 1;
	declare exit handler for sqlexception
	begin
		rollback;
		set p_order_id = null;
	end;
	
	set p_order_id = null;
	set p_out_of_stock_product = null;
	
	start transaction;
	
	insert into 'order' (customer_id, order_date, order_status, total_dollars)
	values (p_customer_id, now(), 'processing', 0.00);
	set p_order_id = last_nsert_id();
	
	open cur_cart;
	read_loop: loop
		fetch cur_cart into v_prod_id, v_qty;
	if v_done = 1 then
		leave read_loop;
	end if;
	
	select current_stock, current_price, is_discontinued
	into v_stock, v_price, v_disc
	from product
	where product_id = v_prod_id
	for update;
	
	if v_disc = true or v_stock < v_qty then
		close cur_cart;
		rollback;
		set p_out_of_stock_product = v_prod_id;
		set p_order_id = null;
		leave proc_label;
	end if;
	
	set v_seq = v_seq + 1;
	
	insert into order_item (order_id, item_seq, product_id, quantity, snapped_price)
	values (p_order_id, v_seq, v_prod_id, v_qty, v_price);
	
	update product
	set current_stock = v_stock - v_qty
	where product_id = v_prod_id;
	
	call log_product_update(v_prod_id, 'UPDATE', null, null, v_stock, v_stock - v_qty, null, p_order_id);
	
	set v_local = v_total + (v_price * v_qty);
	end loop;
	close cur_cart;
	
	update 'order' set total_dollars = v_total where order_id = p_order_id;
	delete from cart_contains where customer_id = p_customer_id;
	
	commit;
	
end //

DELIMITER ; 























