use maseitz;

select product_id, change_time, old_price, new_price, emp_id
from product_history
where product_id = 4
  and (old_price is not null or new_price is not null)
order by change_time;

set @start_time = '2026-09-15 00:00:00';
set @end_time = '2026-10-25 23:59:59';

select
    p.product_id,
    p.product_name,
    greatest(
        coalesce((
            select new_price from product_history
            where product_id = p.product_id and new_price is not null and change_time <= @start_time
            order by change_time desc, seq_no desc limit 1
        ), (
            select old_price from product_history
            where product_id = p.product_id and old_price is not null and change_time > @start_time
            order by change_time asc, seq_no asc limit 1
        ), p.current_price),
        coalesce((
            select max(new_price) from product_history
            where product_id = p.product_id and new_price is not null and change_time between @start_time and @end_time
        ), 0)
    ) as highest_price,
    least(
        coalesce((
            select new_price from product_history
            where product_id = p.product_id and new_price is not null and change_time <= @start_time
            order by change_time desc, seq_no desc limit 1
        ), (
            select old_price from product_history
            where product_id = p.product_id and old_price is not null and change_time > @start_time
            order by change_time asc, seq_no asc limit 1
        ), p.current_price),
        coalesce((
            select min(new_price) from product_history
            where product_id = p.product_id and new_price is not null and change_time between @start_time and @end_time
        ), 99999999.99)
    ) as lowest_price
from product p;

select
    p.product_id,
    p.product_name,
    sum(oi.quantity) as total_sold
from order_items oi
join orders o on oi.order_id = o.order_id
join product p on oi.product_id = p.product_id
where o.order_status <> 'cancelled'
  and o.order_date between '2026-09-01 00:00:00' and '2026-10-31 23:59:59'
group by p.product_id, p.product_name;

select
    product_id,
    product_name,
    current_stock,
    restock_threshold,
    (restock_threshold - current_stock) as quantity_needed
from product
where current_stock < restock_threshold
  and is_discontinued = false;