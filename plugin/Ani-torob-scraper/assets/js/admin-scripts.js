jQuery(document).ready(function($) {
    // بررسی ترب (محصول ساده + متغیر)
    $('.torob-check-price-btn').on('click', function() {
        const btn = $(this),
              pid = btn.data('product-id'),
              url = $('#_torob_scraper_link').val();

        if (!url) {
            alert('لینک ترب را وارد کنید.');
            return;
        }

        btn.prop('disabled', true).text('در حال بررسی…');

        $.post(torob_scraper_vars.ajax_url, {
            action: 'torob_scraper_check_price',
            security: torob_scraper_vars.nonce,
            product_id: pid,
            torob_url: url
        })
        .done(function(res) {
            btn.prop('disabled', false).text('بررسی ترب');

            if (res.success) {
                const price = parseInt(res.data.price, 10);
                $('#torob_cheapest_price_display')
                    .text(price.toLocaleString() + ' تومان')
                    .attr('data-value', price);

                const current  = parseInt($('#torob_current_price_display').data('value'), 10) || 0;
                const min      = parseInt($('#_torob_scraper_min_price').val(), 10) || 0;
                const discount = parseInt($('#_torob_scraper_discount').val(), 10) || 10000;

                const suggested = (current <= price) ? current : Math.max(min, price - discount);

                $('#torob_diff_torob_display').text((current - price).toLocaleString() + ' تومان');
                $('#torob_diff_min_display').text((current - min).toLocaleString() + ' تومان');
                $('#torob_suggested_price_display').text(suggested.toLocaleString() + ' تومان');

                $('.torob-apply-price-btn')
                    .data('cheapest-price', price)
                    .data('min-price', min)
                    .data('discount', discount);

                $('table.widefat tbody tr').each(function() {
                    const row = $(this);
                    const priceVar    = parseInt(row.find('.torob-price-var').data('value'), 10) || 0;
                    const minVar      = parseInt(row.find('.torob-min-var').val(), 10) || 0;
                    const discountVar = parseInt(row.find('.torob-discount-var').val(), 10) || discount;

                    const diff = priceVar - price;
                    const suggestedVar = (priceVar <= price) ? priceVar : Math.max(minVar, price - discountVar);

                    row.find('.torob-diff-var').text(diff.toLocaleString() + ' تومان');
                    row.find('.torob-suggested-var').val(suggestedVar);
                });
            } else {
                alert('❌ خطا: ' + res.data);
            }
        })
        .fail(function() {
            btn.prop('disabled', false).text('بررسی ترب');
            alert('خطای اتصال');
        });
    });
//کد جدید منو تب ها


///
    // اعمال قیمت پیشنهادی متغیرها
    $('.torob-apply-variations-btn').on('click', function() {
        const selected = [];
        $('table.widefat tbody input[type="checkbox"]:checked').each(function() {
            const row = $(this).closest('tr');
            const vid = $(this).val();
            const newPrice = parseInt(row.find('.torob-suggested-var').val(), 10);
            if (vid && newPrice > 0) {
                selected.push({ id: vid, price: newPrice });
            }
        });

        if (selected.length === 0) {
            alert('لطفاً حداقل یک متغیر را انتخاب کنید.');
            return;
        }

        const btn = $(this);
        btn.prop('disabled', true).text('در حال اعمال...');

        $.post(torob_scraper_vars.ajax_url, {
            action: 'torob_scraper_apply_variation_prices',
            security: torob_scraper_vars.nonce,
            updates: selected
        })
        .done(function(res) {
            btn.prop('disabled', false).text('اعمال قیمت پیشنهادی متغیرها');
            if (res.success) {
                alert('✅ قیمت متغیرها بروزرسانی شد.');

                const cheapest = parseInt($('#torob_cheapest_price_display').data('value'), 10) || 0;

                $('table.widefat tbody input[type="checkbox"]:checked').each(function() {
                    const row = $(this).closest('tr');
                    const newPrice = parseInt(row.find('.torob-suggested-var').val(), 10);

                    row.find('.torob-price-var')
                        .text(newPrice.toLocaleString() + ' تومان')
                        .attr('data-value', newPrice);

                    row.find('.torob-diff-var').text((newPrice - cheapest).toLocaleString() + ' تومان');

                    row.addClass('torob-row-updated');
                    setTimeout(() => row.removeClass('torob-row-updated'), 2000);
                });
            } else {
                alert('❌ خطا: ' + res.data);
            }
        })
        .fail(function() {
            btn.prop('disabled', false).text('اعمال قیمت پیشنهادی متغیرها');
            alert('خطای اتصال');
        });
    });

    // 🚀 بارگذاری محصولات در تب "اسکرپ محصولات"
    function loadTorobProducts() {
        const tbody = $('#torob-products-table tbody');
        tbody.html('<tr><td colspan="8">⏳ در حال بارگذاری...</td></tr>');

        $.post(torob_scraper_vars.ajax_url, {
            action: 'torob_scraper_fetch_products',
            security: torob_scraper_vars.nonce,
            type: $('#torob-product-type-filter').val(),
            search: $('#torob-product-search').val()
        })
        .done(function(res) {
            if (res.success && res.data.length > 0) {
                let html = '';
                res.data.forEach(p => {
                    html += `
                        <tr>
                            <td><input type="checkbox" class="torob-product-checkbox" value="${p.id}" /></td>
                            <td>${p.name}</td>
                            <td>${p.type}</td>
                            <td>${p.price.toLocaleString()} تومان</td>
                            <td>${p.cheapest > 0 ? p.cheapest.toLocaleString() + ' تومان' : 'نامشخص'}</td>
                            <td>${p.cheapest > 0 ? (p.price - p.cheapest).toLocaleString() + ' تومان' : '—'}</td>
                            <td><a href="${p.link}" target="_blank">مشاهده</a></td>
                            <td>
                                <button class="button torob-check-now" data-id="${p.id}">بررسی</button>
                                <button class="button button-primary torob-apply-now" data-id="${p.id}">اعمال</button>
                            </td>
                        </tr>`;
                });
                tbody.html(html);
            } else {
                tbody.html('<tr><td colspan="8">📭 محصولی یافت نشد.</td></tr>');
            }
        })
        .fail(function() {
            tbody.html('<tr><td colspan="8">❌ خطا در بارگذاری.</td></tr>');
        });
    }

    $('#torob-refresh-products, #torob-product-type-filter').on('click change', loadTorobProducts);
    $('#torob-product-search').on('keypress', function(e) {
        if (e.which === 13) {
            e.preventDefault();
            loadTorobProducts();
        }
    });

    $('#torob-check-all').on('change', function() {
        $('.torob-product-checkbox').prop('checked', this.checked);
    });

    if ($('#torob-products-table').length) {
        loadTorobProducts();
    }

    // دکمه بررسی در ردیف محصول
    $(document).on('click', '.torob-check-now', function() {
        const btn = $(this);
        const row = btn.closest('tr');
        const pid = btn.data('id');

        btn.prop('disabled', true).text('در حال بررسی...');

        $.post(torob_scraper_vars.ajax_url, {
            action: 'torob_scraper_check_price',
            security: torob_scraper_vars.nonce,
            product_id: pid,
            torob_url: '' // در نسخه بعدی از دیتابیس خوانده می‌شود
        })
        .done(function(res) {
            btn.prop('disabled', false).text('بررسی');

            if (res.success) {
                const cheapest = parseInt(res.data.price, 10);

                const currentPrice = parseInt(row.find('td').eq(3).text().replace(/[^\d]/g, '')) || 0;
                const diff = currentPrice - cheapest;

                row.find('td').eq(4).text(cheapest.toLocaleString() + ' تومان');
                row.find('td').eq(5).text(diff.toLocaleString() + ' تومان');

                row.addClass('torob-row-updated');
                setTimeout(() => row.removeClass('torob-row-updated'), 2000);
            } else {
                alert('❌ خطا: ' + res.data);
            }
        })
        .fail(function() {
            btn.prop('disabled', false).text('بررسی');
            alert('خطای اتصال');
        });
    });

    // دکمه اعمال در ردیف محصول
    $(document).on('click', '.torob-apply-now', function() {
        const btn = $(this);
        const row = btn.closest('tr');
        const pid = btn.data('id');
        const cheapestText = row.find('td').eq(4).text().replace(/[^\d]/g, '');
        const cheapest = parseInt(cheapestText, 10) || 0;

        if (!cheapest) {
            alert('⛔ ابتدا دکمه بررسی را بزنید تا قیمت ترب مشخص شود.');
            return;
        }

        const min = 0;
        const discount = 10000;
        const suggested = Math.max(min, cheapest - discount);

        btn.prop('disabled', true).text('در حال اعمال...');

        $.post(torob_scraper_vars.ajax_url, {
            action: 'torob_scraper_apply_price_ajax',
            security: torob_scraper_vars.nonce,
            product_id: pid,
            min_price: min,
            cheapest: cheapest,
            discount: discount
        })
        .done(function(res) {
            btn.prop('disabled', false).text('اعمال');
            if (res.success) {
                const newPrice = parseInt(res.data.new_price, 10);
                row.find('td').eq(3).text(newPrice.toLocaleString() + ' تومان');
                row.find('td').eq(5).text((newPrice - cheapest).toLocaleString() + ' تومان');

                row.addClass('torob-row-updated');
                setTimeout(() => row.removeClass('torob-row-updated'), 2000);
            } else {
                alert('❌ خطا: ' + res.data);
            }
        })
        .fail(function() {
            btn.prop('disabled', false).text('اعمال');
            alert('خطای اتصال');
        });
    });
});
