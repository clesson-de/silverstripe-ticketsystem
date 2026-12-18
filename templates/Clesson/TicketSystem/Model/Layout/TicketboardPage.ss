<div class="ticketboard-page">
    <% if $Title %>
        <h1>$Title</h1>
    <% end_if %>

    <% if $Content %>
        <div class="ticketboard-page__content">$Content</div>
    <% end_if %>

    <div
        data-ticketboard="true"
        data-api-url="$TicketboardApiUrl"
        data-project-id="$TicketboardProjectId"
        data-locale="$TicketboardLocale"
        data-labels="$TicketboardLabels"
    ></div>
</div>

