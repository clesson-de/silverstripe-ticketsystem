(function () {
    'use strict';

    /**
     * Kanban Board — Drag & Drop handler.
     *
     * Listens for drag events on .kanban-board__card elements and posts status
     * changes to the field's moveTicket endpoint.
     */
    function initKanbanBoards() {
        const boards = document.querySelectorAll('.kanban-board');
        boards.forEach((board) => {
            if (board.dataset.kanbanInitialized) {
                return;
            }
            board.dataset.kanbanInitialized = 'true';
            initBoard(board);
        });
    }
    function initBoard(board) {
        var _a, _b, _c;
        const moveUrl = (_a = board.dataset.moveUrl) !== null && _a !== void 0 ? _a : '';
        const tokenName = (_b = board.dataset.securityTokenName) !== null && _b !== void 0 ? _b : '';
        const tokenValue = (_c = board.dataset.securityTokenValue) !== null && _c !== void 0 ? _c : '';
        const cards = board.querySelectorAll('.kanban-board__card');
        const columns = board.querySelectorAll('.kanban-board__column-body');
        cards.forEach((card) => {
            card.addEventListener('dragstart', (e) => {
                var _a, _b;
                (_a = e.dataTransfer) === null || _a === void 0 ? void 0 : _a.setData('text/plain', (_b = card.dataset.ticketId) !== null && _b !== void 0 ? _b : '');
                if (e.dataTransfer) {
                    e.dataTransfer.effectAllowed = 'move';
                }
                card.classList.add('kanban-board__card--dragging');
            });
            card.addEventListener('dragend', () => {
                card.classList.remove('kanban-board__card--dragging');
            });
        });
        columns.forEach((column) => {
            column.addEventListener('dragover', (e) => {
                e.preventDefault();
                if (e.dataTransfer) {
                    e.dataTransfer.dropEffect = 'move';
                }
                column.classList.add('kanban-board__column-body--drag-over');
                const afterElement = getDragAfterElement(column, e.clientY);
                const dragging = board.querySelector('.kanban-board__card--dragging');
                if (dragging) {
                    if (afterElement === null) {
                        column.appendChild(dragging);
                    }
                    else {
                        column.insertBefore(dragging, afterElement);
                    }
                }
            });
            column.addEventListener('dragleave', () => {
                column.classList.remove('kanban-board__column-body--drag-over');
            });
            column.addEventListener('drop', (e) => {
                var _a, _b, _c;
                e.preventDefault();
                column.classList.remove('kanban-board__column-body--drag-over');
                const ticketId = (_b = (_a = e.dataTransfer) === null || _a === void 0 ? void 0 : _a.getData('text/plain')) !== null && _b !== void 0 ? _b : '';
                const newStatus = (_c = column.dataset.status) !== null && _c !== void 0 ? _c : '';
                if (!ticketId || !newStatus) {
                    return;
                }
                const card = board.querySelector(`[data-ticket-id="${ticketId}"]`);
                if (card) {
                    column.appendChild(card);
                }
                updateColumnCounts(board);
                sendMoveRequest(moveUrl, ticketId, newStatus, tokenName, tokenValue);
            });
        });
    }
    function sendMoveRequest(moveUrl, ticketId, newStatus, tokenName, tokenValue) {
        const formData = new FormData();
        formData.append('TicketID', ticketId);
        formData.append('NewStatus', newStatus);
        formData.append(tokenName, tokenValue);
        fetch(moveUrl, {
            method: 'POST',
            body: formData,
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
            },
        })
            .then((response) => response.json())
            .then((data) => {
            if (!data.success) {
                reloadCmsPanel();
            }
        })
            .catch(() => {
            reloadCmsPanel();
        });
    }
    function getDragAfterElement(container, y) {
        const draggableElements = Array.from(container.querySelectorAll('.kanban-board__card:not(.kanban-board__card--dragging)'));
        const result = draggableElements.reduce((closest, child) => {
            const box = child.getBoundingClientRect();
            const offset = y - box.top - box.height / 2;
            if (offset < 0 && offset > closest.offset) {
                return { offset, element: child };
            }
            return closest;
        }, { offset: Number.NEGATIVE_INFINITY, element: null });
        return result.element;
    }
    function updateColumnCounts(board) {
        const columns = board.querySelectorAll('.kanban-board__column');
        columns.forEach((column) => {
            const body = column.querySelector('.kanban-board__column-body');
            const count = column.querySelector('.kanban-board__column-count');
            if (body && count) {
                count.textContent = String(body.querySelectorAll('.kanban-board__card').length);
            }
        });
    }
    function reloadCmsPanel() {
        if (typeof jQuery !== 'undefined' && jQuery('.cms-container').length) {
            jQuery('.cms-container').entwine('ss').reloadCurrentPanel();
        }
    }
    // Initialize on DOMContentLoaded
    document.addEventListener('DOMContentLoaded', () => {
        initKanbanBoards();
    });
    // Re-init after CMS panel loads (Silverstripe entwine-style)
    if (typeof jQuery !== 'undefined') {
        jQuery(document).on('cms-content-load', () => {
            initKanbanBoards();
        });
    }

})();
