/**
 * Kanban Board — Drag & Drop handler.
 *
 * Listens for drag events on .kanban-board__card elements and posts status
 * changes to the field's moveTicket endpoint.
 */

interface MoveTicketResponse {
    success: boolean;
    message?: string;
    ticketID?: number;
    newStatus?: string;
}

declare const jQuery: any;

function initKanbanBoards(): void {
    const boards = document.querySelectorAll<HTMLElement>('.kanban-board');

    boards.forEach((board) => {
        if (board.dataset.kanbanInitialized) {
            return;
        }
        board.dataset.kanbanInitialized = 'true';
        initBoard(board);
    });
}

function initBoard(board: HTMLElement): void {
    const moveUrl = board.dataset.moveUrl ?? '';
    const tokenName = board.dataset.securityTokenName ?? '';
    const tokenValue = board.dataset.securityTokenValue ?? '';
    const cards = board.querySelectorAll<HTMLElement>('.kanban-board__card');
    const columns = board.querySelectorAll<HTMLElement>('.kanban-board__column-body');

    cards.forEach((card) => {
        card.addEventListener('dragstart', (e: DragEvent) => {
            e.dataTransfer?.setData('text/plain', card.dataset.ticketId ?? '');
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
        column.addEventListener('dragover', (e: DragEvent) => {
            e.preventDefault();
            if (e.dataTransfer) {
                e.dataTransfer.dropEffect = 'move';
            }
            column.classList.add('kanban-board__column-body--drag-over');

            const afterElement = getDragAfterElement(column, e.clientY);
            const dragging = board.querySelector<HTMLElement>('.kanban-board__card--dragging');

            if (dragging) {
                if (afterElement === null) {
                    column.appendChild(dragging);
                } else {
                    column.insertBefore(dragging, afterElement);
                }
            }
        });

        column.addEventListener('dragleave', () => {
            column.classList.remove('kanban-board__column-body--drag-over');
        });

        column.addEventListener('drop', (e: DragEvent) => {
            e.preventDefault();
            column.classList.remove('kanban-board__column-body--drag-over');

            const ticketId = e.dataTransfer?.getData('text/plain') ?? '';
            const newStatus = column.dataset.status ?? '';

            if (!ticketId || !newStatus) {
                return;
            }

            const card = board.querySelector<HTMLElement>(`[data-ticket-id="${ticketId}"]`);
            if (card) {
                column.appendChild(card);
            }

            updateColumnCounts(board);
            sendMoveRequest(moveUrl, ticketId, newStatus, tokenName, tokenValue);
        });
    });
}

function sendMoveRequest(
    moveUrl: string,
    ticketId: string,
    newStatus: string,
    tokenName: string,
    tokenValue: string
): void {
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
        .then((response) => response.json() as Promise<MoveTicketResponse>)
        .then((data) => {
            if (!data.success) {
                reloadCmsPanel();
            }
        })
        .catch(() => {
            reloadCmsPanel();
        });
}

function getDragAfterElement(container: HTMLElement, y: number): HTMLElement | null {
    const draggableElements = Array.from(
        container.querySelectorAll<HTMLElement>('.kanban-board__card:not(.kanban-board__card--dragging)')
    );

    const result = draggableElements.reduce(
        (closest: { offset: number; element: HTMLElement | null }, child) => {
            const box = child.getBoundingClientRect();
            const offset = y - box.top - box.height / 2;

            if (offset < 0 && offset > closest.offset) {
                return { offset, element: child };
            }
            return closest;
        },
        { offset: Number.NEGATIVE_INFINITY, element: null }
    );

    return result.element;
}

function updateColumnCounts(board: HTMLElement): void {
    const columns = board.querySelectorAll<HTMLElement>('.kanban-board__column');

    columns.forEach((column) => {
        const body = column.querySelector<HTMLElement>('.kanban-board__column-body');
        const count = column.querySelector<HTMLElement>('.kanban-board__column-count');

        if (body && count) {
            count.textContent = String(body.querySelectorAll('.kanban-board__card').length);
        }
    });
}

function reloadCmsPanel(): void {
    if (typeof jQuery !== 'undefined' && (jQuery as any)('.cms-container').length) {
        (jQuery as any)('.cms-container').entwine('ss').reloadCurrentPanel();
    }
}

// Initialize on DOMContentLoaded
document.addEventListener('DOMContentLoaded', () => {
    initKanbanBoards();
});

// Re-init after CMS panel loads (Silverstripe entwine-style)
if (typeof jQuery !== 'undefined') {
    (jQuery as any)(document).on('cms-content-load', () => {
        initKanbanBoards();
    });
}


