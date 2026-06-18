document.addEventListener('DOMContentLoaded', function () {
    function toggleByButton(button, targetId, closedText, openedText) {
        var target = document.getElementById(targetId);

        if (!target) {
            return;
        }

        var isHidden = target.classList.contains('hidden-row');

        if (isHidden) {
            target.classList.remove('hidden-row');

            if (openedText) {
                button.textContent = openedText;
            }
        } else {
            target.classList.add('hidden-row');

            if (closedText) {
                button.textContent = closedText;
            }
        }
    }

    function setupSimpleToggle(buttonId, targetId, closedText, openedText) {
        var button = document.getElementById(buttonId);

        if (!button) {
            return;
        }

        button.addEventListener('click', function () {
            toggleByButton(button, targetId, closedText, openedText);
        });
    }

    setupSimpleToggle('toggle-history-content', 'history-content', 'Ver histórico', 'Ocultar');
    setupSimpleToggle('toggle-leads-content', 'leads-content', 'Ver leads', 'Ocultar');
    setupSimpleToggle('toggle-technical-files', 'technical-files-content', 'Ver arquivos técnicos', 'Ocultar');
    setupSimpleToggle('toggle-config-panel', 'config-panel-content', 'Ver configurações', 'Ocultar');

    document.querySelectorAll('.side-nav a[data-open-target], .side-nav a[data-open-subblock]').forEach(function (link) {
        link.addEventListener('click', function () {
            var targetId = link.getAttribute('data-open-target');
            var subblockId = link.getAttribute('data-open-subblock');

            if (targetId) {
                var target = document.getElementById(targetId);

                if (target) {
                    target.classList.remove('hidden-row');
                }
            }

            if (subblockId) {
                var subblock = document.getElementById(subblockId);

                if (subblock) {
                    subblock.classList.remove('hidden-row');
                }
            }
        });
    });

    function setupChatbotQuestionBuilder() {
        document.querySelectorAll('[data-chatbot-add-question-box]').forEach(function (box) {
            var list = box.querySelector('[data-chatbot-new-questions]');
            var template = box.querySelector('[data-chatbot-question-template]');
            var addButton = box.querySelector('[data-add-chatbot-question]');

            if (!list || !template || !addButton) {
                return;
            }

            function bindRemoveButtons(scope) {
                scope.querySelectorAll('[data-remove-chatbot-question]').forEach(function (button) {
                    if (button.getAttribute('data-bound') === '1') {
                        return;
                    }

                    button.setAttribute('data-bound', '1');
                    button.addEventListener('click', function () {
                        var item = button.closest('.chatbot-add-question-item');

                        if (item) {
                            item.remove();
                        }
                    });
                });
            }

            bindRemoveButtons(box);
            box.setAttribute('data-next-question-index', String(list.querySelectorAll('.chatbot-add-question-item').length));

            addButton.addEventListener('click', function () {
                var nextIndex = parseInt(box.getAttribute('data-next-question-index'), 10) || 0;
                var wrapper = document.createElement('div');
                wrapper.innerHTML = template.innerHTML.replace(/__INDEX__/g, String(nextIndex));

                Array.prototype.slice.call(wrapper.children).forEach(function (child) {
                    list.appendChild(child);
                });

                box.setAttribute('data-next-question-index', String(nextIndex + 1));
                bindRemoveButtons(list);
            });
        });
    }

    setupChatbotQuestionBuilder();

    document.querySelectorAll('[data-config-subblock-toggle]').forEach(function (button) {
        button.addEventListener('click', function () {
            var targetId = button.getAttribute('data-config-subblock-toggle');
            var closedText = button.getAttribute('data-closed-text') || 'Ver';
            var openedText = button.getAttribute('data-opened-text') || 'Ocultar';

            toggleByButton(button, targetId, closedText, openedText);
        });
    });

    document.querySelectorAll('[data-user-toggle]').forEach(function (button) {
        button.addEventListener('click', function () {
            var targetId = button.getAttribute('data-user-toggle');
            var closedText = button.getAttribute('data-closed-text') || 'Ver / editar';
            var openedText = button.getAttribute('data-opened-text') || 'Ocultar';

            toggleByButton(button, targetId, closedText, openedText);
        });
    });

    document.querySelectorAll('[data-confirm-message]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            var message = form.getAttribute('data-confirm-message') || 'Confirmar esta ação?';

            if (!window.confirm(message)) {
                event.preventDefault();
            }
        });
    });

    function getRows(table) {
        return Array.prototype.slice.call(table.querySelectorAll('tbody tr'));
    }

    function getPageSize(table) {
        return parseInt(table.getAttribute('data-page-size'), 10) || 10;
    }

    function getPaginationContainer(tableId) {
        return document.querySelector('[data-pagination-for="' + tableId + '"]');
    }

    function showPage(table, pageNumber) {
        var pageSize = getPageSize(table);
        var rows = getRows(table);
        var tableId = table.getAttribute('data-table-id');
        var pagination = getPaginationContainer(tableId);

        if (pageNumber < 1) {
            pageNumber = 1;
        }

        var totalPages = Math.ceil(rows.length / pageSize);

        if (totalPages < 1) {
            totalPages = 1;
        }

        if (pageNumber > totalPages) {
            pageNumber = totalPages;
        }

        var startIndex = (pageNumber - 1) * pageSize;
        var endIndex = startIndex + pageSize;

        rows.forEach(function (row, index) {
            if (index >= startIndex && index < endIndex) {
                row.classList.remove('hidden-row');
            } else {
                row.classList.add('hidden-row');
            }
        });

        table.setAttribute('data-current-page', String(pageNumber));

        if (pagination) {
            Array.prototype.slice.call(pagination.querySelectorAll('button[data-page-number]')).forEach(function (button) {
                button.classList.toggle('active', button.getAttribute('data-page-number') === String(pageNumber));
            });

            var prevButton = pagination.querySelector('[data-page-prev]');
            var nextButton = pagination.querySelector('[data-page-next]');

            if (prevButton) {
                prevButton.disabled = pageNumber <= 1;
            }

            if (nextButton) {
                nextButton.disabled = pageNumber >= totalPages;
            }
        }
    }

    function buildPagination(table) {
        var tableId = table.getAttribute('data-table-id');

        if (!tableId) {
            return;
        }

        var pagination = getPaginationContainer(tableId);

        if (!pagination) {
            return;
        }

        var rows = getRows(table);
        var pageSize = getPageSize(table);
        var totalPages = Math.ceil(rows.length / pageSize);

        pagination.innerHTML = '';

        if (totalPages <= 1) {
            rows.forEach(function (row) {
                row.classList.remove('hidden-row');
            });
            return;
        }

        var prevButton = document.createElement('button');
        prevButton.type = 'button';
        prevButton.textContent = 'Anterior';
        prevButton.setAttribute('data-page-prev', '1');

        prevButton.addEventListener('click', function () {
            var currentPage = parseInt(table.getAttribute('data-current-page'), 10) || 1;
            showPage(table, currentPage - 1);
        });

        pagination.appendChild(prevButton);

        for (var page = 1; page <= totalPages; page++) {
            var pageButton = document.createElement('button');
            pageButton.type = 'button';
            pageButton.textContent = String(page);
            pageButton.setAttribute('data-page-number', String(page));

            pageButton.addEventListener('click', function () {
                showPage(table, parseInt(this.getAttribute('data-page-number'), 10));
            });

            pagination.appendChild(pageButton);
        }

        var nextButton = document.createElement('button');
        nextButton.type = 'button';
        nextButton.textContent = 'Próxima';
        nextButton.setAttribute('data-page-next', '1');

        nextButton.addEventListener('click', function () {
            var currentPage = parseInt(table.getAttribute('data-current-page'), 10) || 1;
            showPage(table, currentPage + 1);
        });

        pagination.appendChild(nextButton);

        showPage(table, 1);
    }

    document.querySelectorAll('.paginated-table').forEach(function (table) {
        buildPagination(table);
    });

    function updateSendScheduleOptions() {
        var modeSelect = document.getElementById('send_delivery_mode');
        var optionsPanel = document.getElementById('send-schedule-options');

        if (!modeSelect || !optionsPanel) {
            return;
        }

        var selectedMode = modeSelect.value || 'send_now';
        var shouldShowOptions = selectedMode !== 'send_now';
        var dateInput = optionsPanel.querySelector('input[name="send_schedule_date"]');
        var timeInput = optionsPanel.querySelector('input[name="send_schedule_time"]');
        var repeatFields = optionsPanel.querySelector('.repeat-settings');
        var requiresScheduleDate = selectedMode === 'schedule_once' || selectedMode === 'schedule_repeat';
        var requiresRepeat = selectedMode === 'send_now_repeat' || selectedMode === 'schedule_repeat';

        if (shouldShowOptions) {
            optionsPanel.classList.remove('hidden-row');
        } else {
            optionsPanel.classList.add('hidden-row');
        }

        if (dateInput) {
            dateInput.required = requiresScheduleDate;
        }

        if (timeInput) {
            timeInput.required = requiresScheduleDate;
        }

        if (repeatFields) {
            if (requiresRepeat) {
                repeatFields.classList.remove('hidden-row');
            } else {
                repeatFields.classList.add('hidden-row');
            }
        }
    }

    var sendDeliveryModeSelect = document.getElementById('send_delivery_mode');

    if (sendDeliveryModeSelect) {
        sendDeliveryModeSelect.addEventListener('change', updateSendScheduleOptions);
        updateSendScheduleOptions();
    }

    function parseBoolean(value, defaultValue) {
        if (typeof value === 'undefined' || value === null || value === '') {
            return defaultValue;
        }

        return String(value) === '1' || String(value).toLowerCase() === 'true';
    }

    function parseInteger(value, defaultValue) {
        var parsed = parseInt(value, 10);

        if (isNaN(parsed)) {
            return defaultValue;
        }

        return parsed;
    }

    function getLeadAlertConfig() {
        var root = document.getElementById('lead-alert-config');

        if (!root) {
            return null;
        }

        var intervalMinutes = parseInteger(root.getAttribute('data-check-interval-minutes'), 1);

        if (intervalMinutes < 1) {
            intervalMinutes = 1;
        }

        if (intervalMinutes > 30) {
            intervalMinutes = 30;
        }

        return {
            alertEnabled: parseBoolean(root.getAttribute('data-alert-enabled'), true),
            notificationEnabled: parseBoolean(root.getAttribute('data-notification-enabled'), true),
            soundEnabled: parseBoolean(root.getAttribute('data-sound-enabled'), false),
            intervalMinutes: intervalMinutes,
            initialLeadCount: parseInteger(root.getAttribute('data-initial-lead-count'), 0),
            endpoint: root.getAttribute('data-endpoint') || 'check_new_leads.php'
        };
    }

    function playLeadAlertSound() {
        try {
            var audioContext = new (window.AudioContext || window.webkitAudioContext)();
            var oscillator = audioContext.createOscillator();
            var gainNode = audioContext.createGain();

            oscillator.type = 'sine';
            oscillator.frequency.setValueAtTime(880, audioContext.currentTime);

            gainNode.gain.setValueAtTime(0.0001, audioContext.currentTime);
            gainNode.gain.exponentialRampToValueAtTime(0.18, audioContext.currentTime + 0.02);
            gainNode.gain.exponentialRampToValueAtTime(0.0001, audioContext.currentTime + 0.45);

            oscillator.connect(gainNode);
            gainNode.connect(audioContext.destination);

            oscillator.start(audioContext.currentTime);
            oscillator.stop(audioContext.currentTime + 0.5);
        } catch (error) {
            return;
        }
    }

    function updateLeadBell(newCount, latestLead) {
        var bell = document.getElementById('lead-alert-bell');
        var badge = document.getElementById('lead-alert-badge');
        var text = document.getElementById('lead-alert-text');

        if (!bell) {
            return;
        }

        if (newCount > 0) {
            bell.classList.add('lead-alert-active');
            bell.setAttribute('title', 'Novo lead recebido');

            if (badge) {
                badge.textContent = String(newCount);
                badge.classList.remove('hidden-row');
            }

            if (text) {
                text.textContent = newCount === 1 ? '1 novo lead' : newCount + ' novos leads';
            }
        } else {
            bell.classList.remove('lead-alert-active');
            bell.setAttribute('title', 'Nenhum novo lead');

            if (badge) {
                badge.textContent = '0';
                badge.classList.add('hidden-row');
            }

            if (text) {
                text.textContent = 'Leads';
            }
        }

        if (latestLead && latestLead.display_name) {
            bell.setAttribute('data-latest-lead', latestLead.display_name);
        }
    }

    function showBrowserLeadNotification(latestLead) {
        if (!('Notification' in window)) {
            return;
        }

        if (Notification.permission !== 'granted') {
            return;
        }

        var title = 'Novo lead recebido';
        var body = 'Um novo lead acabou de entrar pelo chatbot.';

        if (latestLead && latestLead.display_name) {
            body = latestLead.display_name + ' acabou de entrar pelo chatbot.';
        }

        try {
            var notification = new Notification(title, {
                body: body,
                tag: 'zap-qualify-new-lead'
            });

            notification.onclick = function () {
                window.focus();

                var leadsButton = document.getElementById('toggle-leads-content');
                var leadsContent = document.getElementById('leads-content');

                if (leadsButton && leadsContent && leadsContent.classList.contains('hidden-row')) {
                    leadsButton.click();
                }

                var leadsCard = document.getElementById('leads-content');

                if (leadsCard) {
                    leadsCard.scrollIntoView({
                        behavior: 'smooth',
                        block: 'start'
                    });
                }

                notification.close();
            };
        } catch (error) {
            return;
        }
    }

    function setupLeadAlertBell(config) {
        var bell = document.getElementById('lead-alert-bell');

        if (!bell) {
            return;
        }

        bell.addEventListener('click', function () {
            if (config.notificationEnabled && 'Notification' in window && Notification.permission === 'default') {
                Notification.requestPermission();
            }

            var leadsButton = document.getElementById('toggle-leads-content');
            var leadsContent = document.getElementById('leads-content');

            if (leadsButton && leadsContent && leadsContent.classList.contains('hidden-row')) {
                leadsButton.click();
            }

            if (leadsContent) {
                leadsContent.scrollIntoView({
                    behavior: 'smooth',
                    block: 'start'
                });
            }

            updateLeadBell(0, null);
        });
    }

    function startLeadAlertWatcher() {
        var config = getLeadAlertConfig();

        if (!config || !config.alertEnabled) {
            return;
        }

        var lastLeadCount = config.initialLeadCount;
        var firstCheck = true;

        setupLeadAlertBell(config);

        if (config.notificationEnabled && 'Notification' in window && Notification.permission === 'default') {
            var bell = document.getElementById('lead-alert-bell');

            if (bell) {
                bell.setAttribute('title', 'Clique para ativar notificações do navegador');
            }
        }

        function checkLeads() {
            fetch(config.endpoint, {
                method: 'GET',
                credentials: 'same-origin',
                cache: 'no-store'
            })
                .then(function (response) {
                    if (!response.ok) {
                        throw new Error('Falha ao consultar novos leads.');
                    }

                    return response.json();
                })
                .then(function (data) {
                    if (!data || !data.ok) {
                        return;
                    }

                    var currentLeadCount = parseInteger(data.lead_count, 0);
                    var newCount = currentLeadCount - lastLeadCount;

                    if (firstCheck) {
                        lastLeadCount = currentLeadCount;
                        firstCheck = false;
                        return;
                    }

                    if (newCount > 0) {
                        updateLeadBell(newCount, data.latest_lead || null);

                        if (config.notificationEnabled) {
                            if ('Notification' in window && Notification.permission === 'granted') {
                                showBrowserLeadNotification(data.latest_lead || null);
                            }
                        }

                        if (config.soundEnabled) {
                            playLeadAlertSound();
                        }

                        lastLeadCount = currentLeadCount;
                    } else if (newCount < 0) {
                        lastLeadCount = currentLeadCount;
                        updateLeadBell(0, null);
                    }
                })
                .catch(function () {
                    return;
                });
        }

        setTimeout(checkLeads, 5000);
        setInterval(checkLeads, config.intervalMinutes * 60 * 1000);
    }

    startLeadAlertWatcher();
});
