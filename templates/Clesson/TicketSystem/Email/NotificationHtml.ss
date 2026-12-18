<% if $Type == 'warning' %>
<table width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:16px;">
    <tr>
        <td style="background:#fff3cd;border:1px solid #ffc107;border-radius:4px;padding:12px 16px;color:#856404;font-size:14px;">
            ⚠️ <strong><%t Clesson\TicketSystem\Email\Notification.WARNING 'Warning' %></strong>
        </td>
    </tr>
</table>
<% end_if %>

<table width="100%" cellpadding="0" cellspacing="0">
    <tr>
        <td style="font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;font-size:14px;line-height:1.6;color:#333;">
            $Body.RAW
        </td>
    </tr>
</table>

