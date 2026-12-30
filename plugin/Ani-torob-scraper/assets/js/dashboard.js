// dashboard.js (نسخه جدید با منطق والد کامل‌تر + بروزرسانی مطمئن زیرردیف‌ها)
jQuery(document).ready(function ($) {
  const pendingChildrenMap = {}; // ⬅️ نگهداری زیرردیف‌هایی که باید منتظر پاسخ والد بمانند

  function getSelectedProductIds() {
    let ids = [];
    $('input[name="selected_products[]"]:checked').each(function () {
      ids.push($(this).val());
    });
    return ids;
  }

  function showLoading(message = 'در حال پردازش...') {
    const $target = $('#bulk-apply-button');
    if ($target.length) {
      if ($('#torob-loader').length === 0) {
        $('<div id="torob-loader" style="margin-top: 10px; background:#007cba;color:white;padding:8px 12px;border-radius:5px;font-weight:bold;box-shadow:0 0 10px rgba(0,0,0,0.3)">' + message + '</div>')
          .insertAfter($target)
          .hide()
          .fadeIn();
      } else {
        $('#torob-loader').text(message).fadeIn();
      }
    } else {
      if ($('#torob-loader').length === 0) {
        $('body').append('<div id="torob-loader" style="position:fixed;top:20px;right:20px;background:#007cba;color:white;padding:8px 12px;border-radius:5px;z-index:999999;font-weight:bold;box-shadow:0 0 10px rgba(0,0,0,0.3)">' + message + '</div>');
      } else {
        $('#torob-loader').text(message).show();
      }
    }
  }

  function hideLoading() {
    $('#torob-loader').fadeOut();
  }

  function applyResponseToRow(id, data) {
    const $row = $(`#torob-row-${id}`);
    if (!$row.length) return;

    $row.removeClass('torob-row-error torob-row-updated').addClass('torob-row-success');

    if (data && typeof data === 'object') {
      if ('new_price' in data && Number(data.new_price) > 0 && $row.find('.our-price').length) {
        $row.find('.our-price').text(Number(data.new_price).toLocaleString() + ' تومان');
      }
      if ('cheapest_price' in data && Number(data.cheapest_price) > 0 && $row.find('.torob-price').length) {
        $row.find('.torob-price').text(Number(data.cheapest_price).toLocaleString() + ' تومان');
      }
      if ('new_price' in data && 'cheapest_price' in data && Number(data.new_price) > 0 && Number(data.cheapest_price) > 0 && $row.find('.price-diff').length) {
        const diff = Number(data.new_price) - Number(data.cheapest_price);
        $row.find('.price-diff').text(Number(diff).toLocaleString() + ' تومان');
      }
    }
  }

  async function fetchBulkAction(id, action) {
    return new Promise((resolve) => {
      $.ajax({
        method: 'POST',
        url: torobScraper.ajax_url,
        data: {
          action: 'torob_scraper_bulk_action',
          security: torobScraper.nonce,
          bulk_action: action,
          selected_ids: [id],
        },
        success: function (response) {
          console.log(`✅ [${id}] موفقیت:`, response);
          resolve({ id, response });
        },
        error: function (xhr) {
          console.error(`❌ [${id}] خطا:`, xhr.responseText);
          resolve({ id, response: null });
        },
      });
    });
  }

  async function processBulkQueue(action) {
    const originalIds = getSelectedProductIds();
    if (originalIds.length === 0) {
      alert('هیچ محصولی انتخاب نشده است.');
      return;
    }

    showLoading('🚀 در حال پردازش گروهی محصولات...');

    const idsToProcess = [];
    const alreadyAdded = new Set();

    originalIds.forEach((id) => {
      const $row = $(`#torob-row-${id}`);
      const parentId = $row.data('parent-id');
      if (parentId) {
        if (!alreadyAdded.has(parentId)) {
          idsToProcess.push(parentId);
          alreadyAdded.add(parentId);
        }
        if (!pendingChildrenMap[parentId]) pendingChildrenMap[parentId] = [];
        pendingChildrenMap[parentId].push(id);
      } else {
        if (!alreadyAdded.has(id)) {
          idsToProcess.push(id);
          alreadyAdded.add(id);
        }
      }
    });

    for (const id of idsToProcess) {
      console.log(`⏳ شروع پردازش ID: ${id}`);
      const { response } = await fetchBulkAction(id, action);
      if (!response || !response.success) {
        console.error(`❌ عملیات ناموفق برای ID: ${id}`);
      }
      const data = response ? response.data : null;

      if (pendingChildrenMap[id] && pendingChildrenMap[id].length > 0) {
        const childIds = pendingChildrenMap[id];
        delete pendingChildrenMap[id];
        childIds.forEach((childId) => {
          applyResponseToRow(childId, data);
        });
      }

      applyResponseToRow(id, data);
    }

    hideLoading();
  }

  $('#bulk-check-button').on('click', function () {
    processBulkQueue('check');
  });

  $('#bulk-apply-button').on('click', function () {
    processBulkQueue('apply');
  });

// Formatter options برای تاریخ و ساعت
const dateOpts = {
  calendar: 'persian',
  timeZone: 'Asia/Tehran',
  year:   'numeric',
  month:  '2-digit',
  day:    '2-digit',
  hour:   '2-digit',
  minute: '2-digit',
  second: '2-digit'
};
  // بارگذاری لیست کرون‌جاب‌ها
  function loadCronJobs() {
    $.post(torobScraper.ajax_url, {
      action: 'torob_scraper_get_cron_jobs',
      _ajax_nonce: torobScraper.cron_nonce
    }, function (res) {
      if (res.success) {
        const jobs = res.data;
        const $tbody = $('#torob-cron-table-body');
        $tbody.empty();
        jobs.forEach((job) => {
          // استفاده از toLocaleString با optionهای تنظیم‌شده
          const nextRun = (job.next_run && job.next_run !== '—')
              ? new Date(job.next_run.replace(' ', 'T'))
                .toLocaleString('fa-IR', dateOpts)
            : '—';
          const lastRun = (job.last_run && job.last_run !== '—')
          ? new Date(job.last_run.replace(' ', 'T'))
              .toLocaleString('fa-IR', dateOpts)
          : '—';

          const row = `
            <tr>
              <td>${job.name}</td>
              <td>${job.action_type}</td>
              <td>${job.scrap_list_name || '—'}</td>
              <td>${nextRun}</td>
              <td>${lastRun}</td>
              <td>${job.details || '—'}</td>
              <td>${job.status}</td>
              <td>
                <button class="button button-secondary toggle-cron-status-btn" data-cron-id="${job.id}">
                    ${job.status === 'active' ? '⏸️ غیرفعال کن' : '▶️ فعال کن'}
                 </button>    
                <button class="button button-danger delete-cron-btn" data-cron-id="${job.id}">🗑️ حذف</button>
              </td>
            </tr>
          `;
          $tbody.append(row);
        });
      } else {
        alert('⚠️ خطا در بارگذاری کرون‌جاب‌ها');
      }
    });
  }

  // ✅ فرم افزودن کرون‌جاب جدید با کلیک
  $('#add-cron-job-btn').on('click', function (e) {
    e.preventDefault();
    const $form = $('#torob-add-cron-form');
    const $button = $(this);
    const $tableBody = $('#torob-cron-table-body');

    $button.prop('disabled', true).text('⏳ در حال افزودن...');

    const data = {
      action: 'torob_scraper_add_cron_job',
      cron_name: $form.find('[name="cron_name"]').val(),
      cron_action: $form.find('[name="cron_action"]').val(),
      cron_list_id: $form.find('[name="cron_list_id"]').val(),
      cron_interval_value: $form.find('[name="cron_interval_value"]').val(),
      cron_interval_unit: $form.find('[name="cron_interval_unit"]').val(),
      _ajax_nonce: torobScraper.cron_nonce // ✅ تغییر این خط
    };

    $.post(torobScraper.ajax_url, data)
      .done(function (res) {
        $button.prop('disabled', false).text('➕ افزودن کرون‌جاب');

        if (res.success && res.data) {
          const job = res.data;
          const newRow = `
            <tr>
              <td>${job.name}</td>
              <td>${job.action_type}</td>
              <td>${job.scrap_list_name || '—'}</td>
              <td>${job.interval}</td>
              <td>${job.last_run ? job.last_run : '—'}</td>
              <td>${job.status}</td>
              <td>—</td>
            </tr>
          `;
          $tableBody.append(newRow);
        } else {
          alert('⚠️ خطا در افزودن کرون‌جاب');
        }
      })
      .fail(function (xhr, status, error) {
        $button.prop('disabled', false).text('➕ افزودن کرون‌جاب');
        console.error('❌ خطای AJAX:', status, error, xhr.responseText);
        alert('⚠️ درخواست افزودن کرون‌جاب با خطا مواجه شد.');
      });
  });

  // ✅ اجرای اولیه بارگذاری کرون‌جاب‌ها هنگام لود صفحه
  loadCronJobs();

//  to active or deactivate cron jobs buttons

$(document).on('click', '.toggle-cron-status-btn', function () {
  const $btn = $(this);
  const jobId = $btn.data('cron-id');

  $btn.prop('disabled', true).text('⏳ در حال تغییر...');

  $.post(torobScraper.ajax_url, {
    action: 'torob_scraper_toggle_cron_status',
    _ajax_nonce: torobScraper.cron_nonce,
    job_id: jobId
  }, function (res) {
    if (res.success) {
      loadCronJobs(); // جدول رو مجدد لود کن
    } else {
      alert('❌ خطا در تغییر وضعیت: ' + res.data);
    }
  }).always(() => {
    $btn.prop('disabled', false);
  });
});
// delete cron job
$(document).on('click', '.delete-cron-btn', function () {
    const button = $(this);
    const cronId = button.data('cron-id');

    if (!confirm("آیا از حذف این کرون‌جاب مطمئن هستید؟")) return;

    button.prop('disabled', true).text("⏳ در حال حذف...");

    $.post(ajaxurl, {
        action: 'torob_scraper_delete_cron_job',
        _ajax_nonce: torobScraper.cron_nonce,
        cron_id: cronId,
    }, function (response) {
        if (response.success) {
            // حذف ردیف از جدول
            button.closest('tr').remove();
            alert('✅ کرون‌جاب با موفقیت حذف شد.');
        } else {
            alert("❌ خطا در حذف کرون‌جاب: " + (response.data?.message || "نامشخص"));
            button.prop('disabled', false).text("🗑️ حذف");
        }
    });
});

});



// js code for min price buttons on general tab
document.addEventListener("DOMContentLoaded", function () {
    const ajaxurl = torobScraper.ajax_url;

    const actions = [
        {
            id: "torob-apply-minimum-toman-btn",
            confirm: "آیا مطمئن هستید که می‌خواهید کف قیمت فروش تومانی (انبوه) را اعمال کنید؟",
            success: "✅ کف قیمت فروش تومانی با موفقیت اعمال شد.",
            action: "torob_apply_min_price_toman_bulk",
            extra: () => ({
                percentage: document.getElementById("torob_minimum_toman_percent").value
            })
        },
        {
            id: "torob-apply-minimum-currency-btn",
            confirm: "آیا مطمئن هستید که می‌خواهید کف قیمت فروش ارزی (انبوه) را اعمال کنید؟",
            success: "✅ کف قیمت فروش ارزی با موفقیت اعمال شد.",
            action: "torob_apply_min_price_currency_bulk",
            extra: () => ({
                percentage: document.getElementById("torob_minimum_currency_percent").value
            })
        },
        {
            id: "torob-update-from-currency-btn",
            confirm: "آیا مطمئن هستید که می‌خواهید کف قیمت فروش تومانی محصولات وابسته به نرخ ارز را بروزرسانی کنید؟",
            success: "✅ بروزرسانی کف قیمت تومانی محصولات وابسته به نرخ ارز با موفقیت انجام شد.",
            action: "torob_update_min_price_toman_currency",
            extra: () => ({})
        }
    ];

    actions.forEach(action => {
        const btn = document.getElementById(action.id);
        if (btn) {
            btn.addEventListener("click", function () {
                if (!confirm(action.confirm)) return;

                // داده‌های ارسالی
                const data = new FormData();
                data.append("action", action.action);
                data.append("security", torobScraper.nonce);

                const extra = action.extra ? action.extra() : {};
                for (let key in extra) {
                    data.append(key, extra[key]);
                }

                // 🔹 غیرفعال کردن دکمه و نمایش متن در حال اجرا
                btn.disabled = true;
                btn.dataset.originalText = btn.innerHTML;
                btn.innerHTML = "⏳ در حال اجرا...";

                fetch(ajaxurl, {
                    method: "POST",
                    credentials: "same-origin",
                    body: data
                })
                    .then(res => res.json())
                    .then(res => {
                        if (res.success) {
                            showMessage(btn, res.data.message || action.success, true);

                            // 🔹 مخصوص دکمه سوم: بروزرسانی جدول وضعیت
                            if (action.id === "torob-update-from-currency-btn" && res.data.meta) {
                                const valuesRow = document.getElementById("torob-currency-update-values");
                                if (valuesRow) {
                                    const tds = valuesRow.querySelectorAll("td");
                                    if (tds.length === 3) {
                                        tds[0].textContent = res.data.meta.last_update || "—";
                                        tds[1].textContent = res.data.meta.last_rate || "—";
                                        tds[2].textContent = res.data.meta.current_rate || "—";
                                    }
                                }
                            }

                        } else {
                            // حالت خاص دکمه ۳: نیاز به تأیید دوباره
                            if (res.data && res.data.confirm_needed) {
                                if (confirm(res.data.message)) {
                                    // ارسال مجدد با force=yes
                                    const forceData = new FormData();
                                    forceData.append("action", action.action);
                                    forceData.append("security", torobScraper.nonce);
                                    forceData.append("force", "yes");

                                    fetch(ajaxurl, {
                                        method: "POST",
                                        credentials: "same-origin",
                                        body: forceData
                                    })
                                        .then(r => r.json())
                                        .then(r => {
                                            if (r.success) {
                                                showMessage(btn, r.data.message, true);

                                                // 🔹 آپدیت جدول هم در حالت force
                                                if (action.id === "torob-update-from-currency-btn" && r.data.meta) {
                                                    const valuesRow = document.getElementById("torob-currency-update-values");
                                                    if (valuesRow) {
                                                        const tds = valuesRow.querySelectorAll("td");
                                                        if (tds.length === 3) {
                                                            tds[0].textContent = r.data.meta.last_update || "—";
                                                            tds[1].textContent = r.data.meta.last_rate || "—";
                                                            tds[2].textContent = r.data.meta.current_rate || "—";
                                                        }
                                                    }
                                                }

                                            } else {
                                                showMessage(btn, r.data.message || "❌ خطا در اجرای عملیات", false);
                                            }
                                        })
                                        .finally(() => {
                                            btn.disabled = false;
                                            btn.innerHTML = btn.dataset.originalText;
                                        });
                                } else {
                                    btn.disabled = false;
                                    btn.innerHTML = btn.dataset.originalText;
                                }
                            } else {
                                showMessage(btn, res.data.message || "❌ خطا در اجرای عملیات", false);
                            }
                        }
                    })
                    .catch(() => {
                        showMessage(btn, "❌ خطا در ارتباط با سرور", false);
                    })
                    .finally(() => {
                        btn.disabled = false;
                        btn.innerHTML = btn.dataset.originalText;
                    });
            });
        }
    });

    function showMessage(btn, msg, success = true) {
        let msgBox = document.createElement("div");
        msgBox.textContent = msg;
        msgBox.style.marginTop = "10px";
        msgBox.style.padding = "8px 12px";
        msgBox.style.backgroundColor = success ? "#dff0d8" : "#f8d7da";
        msgBox.style.border = success ? "1px solid #b2d8b2" : "1px solid #e0aeb2";
        msgBox.style.color = success ? "#2d662d" : "#842029";
        msgBox.style.borderRadius = "4px";
        msgBox.style.fontWeight = "bold";

        btn.insertAdjacentElement("afterend", msgBox);

        setTimeout(() => {
            msgBox.remove();
        }, 4000);
    }
});
