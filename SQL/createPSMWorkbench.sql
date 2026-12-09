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
    insert into employee (employee_id, username, email, password, password_reset)
    values (p_employee_id, p_username, p_email, sha2(p_temp_password, 256), true);
end //

create procedure insert_category(in p_category_id int, in p_category_name varchar(50), in p_description varchar(255))
begin
    insert into categories (category_id, category_name, description)
    values (p_category_id, p_category_name, p_description);
end //

create procedure insert_product(in p_product_id int, in p_category_id int, in p_product_name varchar(50), in p_current_price decimal(10, 2), in p_image_url varchar(255), in p_restock_threshold int, in p_current_stock int, in p_emp_id int)
begin
    declare v_next_seq int;

    insert into product (product_id, category_id, product_name, current_price, image_url, restock_threshold, current_stock, is_discontinued)
    values (p_product_id, p_category_id, p_product_name, p_current_price, p_image_url, p_restock_threshold, p_current_stock, false);

    select coalesce(max(seq_no), 0) + 1 into v_next_seq
    from product_history
    where product_id = p_product_id;

    insert into product_history (product_id, seq_no, change_time, action, old_price, new_price, old_stock, new_stock, emp_id, cust_id, order_id)
    values (p_product_id, v_next_seq, now(), 'INSERT', null, p_current_price, null, p_current_stock, p_emp_id, null, null);
end //

create procedure log_product_update(in p_product_id int, in p_action enum('INSERT', 'UPDATE', 'DELETE'), in p_old_price decimal(10, 2), in p_new_price decimal(10, 2), in p_old_stock int, in p_new_stock int, in p_emp_id int, in p_cust_id int, in p_order_id int)
begin
    declare v_next_seq int;

    select coalesce(max(seq_no), 0) + 1 into v_next_seq
    from product_history
    where product_id = p_product_id;

    insert into product_history (product_id, seq_no, change_time, action, old_price, new_price, old_stock, new_stock, emp_id, cust_id, order_id)
    values (p_product_id, v_next_seq, now(), p_action, p_old_price, p_new_price, p_old_stock, p_new_stock, p_emp_id, p_cust_id, p_order_id);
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
        select product_id, quantity from shopping_carts where customer_id = p_customer_id;

    declare continue handler for not found set v_done = 1;
    declare exit handler for sqlexception
    begin
        rollback;
        set p_order_id = null;
    end;

    set p_order_id = null;
    set p_out_of_stock_product = null;

    start transaction;

    insert into orders (customer_id, order_date, order_status, total_dollars)
    values (p_customer_id, now(), 'processing', 0.00);
    set p_order_id = last_insert_id();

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

        insert into order_items (order_id, product_id, item_seq, quantity, price)
        values (p_order_id, v_prod_id, v_seq, v_qty, v_price);

        update product
        set current_stock = v_stock - v_qty
        where product_id = v_prod_id;

        call log_product_update(v_prod_id, 'UPDATE', null, null, v_stock, v_stock - v_qty, null, p_customer_id, p_order_id);

        set v_total = v_total + (v_price * v_qty);
    end loop;
    close cur_cart;

    update orders set total_dollars = v_total where order_id = p_order_id;
    delete from shopping_carts where customer_id = p_customer_id;

    commit;
end //

DELIMITER ;