<div class="kanban-board" id="$ID"
     data-move-url="$MoveTicketLink"
     data-security-token-name="$SecurityTokenName"
     data-security-token-value="$SecurityToken">


    <div class="kanban-board__columns">
        <% loop $Columns %>
        <div class="kanban-board__column" data-status="$status">
            <div class="kanban-board__column-header">
                <span class="kanban-board__column-title">$label</span>
                <span class="kanban-board__column-count">$tickets.Count</span>
            </div>
            <div class="kanban-board__column-body" data-status="$status">
                <% loop $tickets %>
                <div class="kanban-board__card" draggable="true" data-ticket-id="$ID">
                    <div class="kanban-board__card-header">
                        <span class="kanban-board__card-number">$TicketNumber</span>
                        <% if $Priority %>
                        <span class="kanban-board__card-priority kanban-board__card-priority--$Priority">$Priority</span>
                        <% end_if %>
                    </div>
                    <div class="kanban-board__card-summary">$Summary</div>
                    <% if $Assignee %>
                    <div class="kanban-board__card-assignee">$Assignee.Name</div>
                    <% end_if %>
                </div>
                <% end_loop %>
            </div>
        </div>
        <% end_loop %>
    </div>
</div>

