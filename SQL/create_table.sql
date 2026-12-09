use maseitz;

drop table if exists product_history;
drop table if exists order_items;
drop table if exists orders;
drop table if exists shopping_carts;
drop table if exists product;
drop table if exists categories;
drop table if exists customers;
drop table if exists employee;

create table employee (
    employee_id int primary key,
    username varchar(50) not null unique,
    email varchar(100) not null unique,
    password varchar(64) not null,
    password_reset bool not null default true
);

create table categories (
    category_id int primary key,
    category_name varchar(50) not null unique,
    description varchar(255)
);

create table product (
    product_id int primary key,
    category_id int not null,
    product_name varchar(50) not null,
    current_price decimal(10, 2) not null,
    image_url varchar(255),
    restock_threshold int not null,
    current_stock int not null,
    is_discontinued bool not null default false,
    foreign key (category_id) references categories(category_id)
);

create table customers (
    customer_id int primary key,
    username varchar(50) not null unique,
    password_hash varchar(64) not null,
    first_name varchar(50) not null,
    last_name varchar(50) not null,
    email varchar(100) not null unique,
    shipping_address varchar(100) not null
);

create table shopping_carts (
    customer_id int,
    product_id int,
    quantity int not null,
    primary key (customer_id, product_id),
    foreign key (customer_id) references customers(customer_id),
    foreign key (product_id) references product(product_id)
);

create table orders (
    order_id int auto_increment primary key,
    customer_id int not null,
    order_date datetime not null,
    order_status enum('processing', 'shipped', 'delivered', 'cancelled') not null default 'processing',
    total_dollars decimal(10, 2) not null default 0.00,
    foreign key (customer_id) references customers(customer_id)
);

create table order_items (
    order_id int,
    product_id int,
    item_seq int not null,
    quantity int not null,
    price decimal(10, 2) not null,
    primary key (order_id, product_id),
    foreign key (order_id) references orders(order_id),
    foreign key (product_id) references product(product_id)
);

create table product_history (
    history_id int auto_increment primary key,
    product_id int not null,
    seq_no int not null,
    change_time timestamp not null default current_timestamp,
    action enum('INSERT', 'UPDATE', 'DELETE') not null,
    old_price decimal(10, 2),
    new_price decimal(10, 2),
    old_stock int,
    new_stock int,
    emp_id int,
    cust_id int,
    order_id int,
    foreign key (product_id) references product(product_id),
    foreign key (emp_id) references employee(employee_id),
    foreign key (cust_id) references customers(customer_id),
    foreign key (order_id) references orders(order_id)
);