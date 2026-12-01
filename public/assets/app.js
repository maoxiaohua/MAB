(() => {
    'use strict';

    // Mobile navigation
    const body = document.body;
    const sidebar = document.getElementById('sidebar');
    const sidebarToggle = document.getElementById('sidebar-toggle');
    const scrim = document.getElementById('sidebar-scrim');

    const setSidebar = (open) => {
        if (!sidebar || !sidebarToggle || !scrim) {
            return;
        }
        body.classList.toggle('sidebar-open', open);
        sidebarToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        scrim.hidden = !open;
        body.style.overflow = open ? 'hidden' : '';
    };

    if (sidebarToggle) {
        sidebarToggle.addEventListener('click', () => setSidebar(!body.classList.contains('sidebar-open')));
    }
    if (scrim) {
        scrim.addEventListener('click', () => setSidebar(false));
    }
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            setSidebar(false);
            hideChartTip();
        }
    });
    const desktopQuery = window.matchMedia('(min-width: 961px)');
    const handleDesktop = (event) => {
        if (event.matches) {
            setSidebar(false);
        }
    };
    if (typeof desktopQuery.addEventListener === 'function') {
        desktopQuery.addEventListener('change', handleDesktop);
    }

    // Flash messages
    document.querySelectorAll('.toast-close').forEach((button) => {
        button.addEventListener('click', () => {
            const toast = button.closest('.toast');
            if (!toast) {
                return;
            }
            toast.classList.add('is-leaving');
            window.setTimeout(() => toast.remove(), 190);
        });
    });
    document.querySelectorAll('.toast-success, .toast-info').forEach((toast) => {
        window.setTimeout(() => {
            if (!toast.isConnected) {
                return;
            }
            toast.classList.add('is-leaving');
            window.setTimeout(() => toast.remove(), 190);
        }, 6500);
    });

    // Password visibility
    document.querySelectorAll('[data-toggle-password]').forEach((button) => {
        button.addEventListener('click', () => {
            const target = document.getElementById(button.dataset.togglePassword);
            if (!target) {
                return;
            }
            const show = target.type === 'password';
            target.type = show ? 'text' : 'password';
            button.setAttribute('aria-label', show ? '隐藏密码' : '显示密码');
            button.classList.toggle('is-revealed', show);
        });
    });

    const copyText = async (text) => {
        if (navigator.clipboard && window.isSecureContext) {
            await navigator.clipboard.writeText(text);
            return;
        }
        const helper = document.createElement('textarea');
        helper.value = text;
        helper.setAttribute('readonly', 'readonly');
        helper.style.position = 'fixed';
        helper.style.opacity = '0';
        document.body.appendChild(helper);
        helper.select();
        document.execCommand('copy');
        helper.remove();
    };

    document.querySelectorAll('[data-copy-target]').forEach((button) => {
        button.addEventListener('click', async () => {
            const target = document.querySelector(button.dataset.copyTarget);
            if (!target) {
                return;
            }
            const text = target.innerText || target.textContent || '';
            const original = button.innerHTML;
            try {
                await copyText(text);
                button.classList.add('is-copied');
                button.textContent = '✓ 已复制';
                window.setTimeout(() => {
                    button.classList.remove('is-copied');
                    button.innerHTML = original;
                }, 1900);
            } catch (error) {
                button.textContent = '复制失败';
                window.setTimeout(() => {
                    button.innerHTML = original;
                }, 1900);
            }
        });
    });

    // Confirmation prompts
    document.querySelectorAll('form[data-confirm]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (!window.confirm(form.dataset.confirm || '确认执行该操作？')) {
                event.preventDefault();
            }
        });
    });

    // Select-all and selected count
    document.querySelectorAll('[data-check-all]').forEach((master) => {
        const table = document.getElementById(master.dataset.checkAll);
        if (!table) {
            return;
        }
        const boxes = () => Array.from(table.querySelectorAll('tbody input[type="checkbox"]'));
        const counter = document.getElementById('selected-count');

        const updateState = () => {
            const all = boxes();
            const checked = all.filter((box) => box.checked).length;
            master.checked = all.length > 0 && checked === all.length;
            master.indeterminate = checked > 0 && checked < all.length;
            if (counter) {
                counter.textContent = checked > 0 ? `已选择 ${checked} 台设备` : '未选择设备';
            }
        };

        master.addEventListener('change', () => {
            boxes().forEach((box) => {
                box.checked = master.checked;
            });
            updateState();
        });
        boxes().forEach((box) => box.addEventListener('change', updateState));
        updateState();
    });

    const bulkForm = document.getElementById('devices-bulk-form');
    if (bulkForm) {
        bulkForm.addEventListener('submit', (event) => {
            const selected = bulkForm.querySelectorAll('tbody input[name="ids[]"]:checked');
            if (selected.length === 0) {
                event.preventDefault();
                window.alert('请先勾选要操作的设备。');
                return;
            }
            const action = bulkForm.querySelector('[name="bulk_action"]')?.value || '';
            if (action === '') {
                event.preventDefault();
                window.alert('请选择批量操作。');
                return;
            }
            if (action === 'assign_group' && !bulkForm.querySelector('[name="bulk_group_id"]')?.value) {
                event.preventDefault();
                window.alert('请选择目标分组。');
                return;
            }
            if (action === 'delete' && !window.confirm(`确认删除选中的 ${selected.length} 台设备？此操作不可撤销。`)) {
                event.preventDefault();
            }
        });
    }

    const bundleForm = document.getElementById('nas-bundle-form');
    if (bundleForm) {
        bundleForm.addEventListener('submit', (event) => {
            const selected = bundleForm.querySelectorAll('input[name="ids[]"]:checked');
            if (selected.length === 0) {
                event.preventDefault();
                window.alert('请先勾选要导出配置的交换机。');
            }
        });
    }

    // Vendor template hints
    document.querySelectorAll('select[data-vendor-select]').forEach((select) => {
        select.addEventListener('change', () => {
            const option = select.options[select.selectedIndex];
            const hintTarget = document.getElementById(select.dataset.hintTarget || '');
            const portTarget = document.getElementById(select.dataset.portTarget || '');
            if (hintTarget) {
                hintTarget.textContent = option.dataset.hint || '';
            }
            if (portTarget && option.dataset.defaultPorts !== undefined) {
                portTarget.value = option.dataset.defaultPorts;
            }
        });
    });

    // Chart tooltip
    const chartTip = document.getElementById('chart-tooltip');
    const chartColumns = document.querySelectorAll('.chart-col[data-time]');

    const positionChartTip = (x, y) => {
        if (!chartTip) {
            return;
        }
        const padding = 12;
        const width = chartTip.offsetWidth || 150;
        const height = chartTip.offsetHeight || 50;
        let left = x + 14;
        let top = y - height - 12;
        if (left + width + padding > window.innerWidth) {
            left = x - width - 14;
        }
        if (top < padding) {
            top = y + 16;
        }
        chartTip.style.left = `${Math.max(padding, left)}px`;
        chartTip.style.top = `${Math.max(padding, top)}px`;
    };

    const showChartTip = (column, x, y) => {
        if (!chartTip) {
            return;
        }
        chartTip.textContent = '';
        const title = document.createElement('strong');
        title.textContent = column.dataset.time || '';
        const line = document.createElement('div');
        line.textContent = `通过 ${column.dataset.accept || 0} · 拒绝 ${column.dataset.reject || 0}`;
        chartTip.append(title, line);
        chartTip.hidden = false;
        positionChartTip(x, y);
    };

    const hideChartTip = () => {
        if (chartTip) {
            chartTip.hidden = true;
        }
    };

    chartColumns.forEach((column) => {
        column.addEventListener('mouseenter', (event) => showChartTip(column, event.clientX, event.clientY));
        column.addEventListener('mousemove', (event) => positionChartTip(event.clientX, event.clientY));
        column.addEventListener('mouseleave', hideChartTip);
        column.addEventListener('focus', () => {
            const rect = column.getBoundingClientRect();
            showChartTip(column, rect.left + rect.width / 2, rect.top + rect.height / 2);
        });
        column.addEventListener('blur', hideChartTip);
    });
})();
