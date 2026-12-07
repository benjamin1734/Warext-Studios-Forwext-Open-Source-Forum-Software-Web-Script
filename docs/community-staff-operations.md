# Community staff operations

The core migration creates the community and staff role catalog, staff service history, discipline appeal records, and immutable weekly/monthly moderation summaries. It runs with the normal database migration command during install or update.

Premium, Forwext, and Pass membership roles are installed as assignable placeholders. Their entitlements remain unconfigured until the membership benefits are defined.

## Automated role transitions and reports

Run the lifecycle worker daily at 04:15 UTC using the same PHP CLI installation and environment as the site:

```cron
15 4 * * * /usr/bin/php /path/to/Forwext/bin/community-lifecycle-worker.php >> /path/to/Forwext/storage/logs/community-lifecycle.log 2>&1
```

On Windows Server, create a Task Scheduler task with the PHP CLI executable, argument `C:\path\to\Forwext\bin\community-lifecycle-worker.php`, and the Forwext installation directory as the working directory. Keep the task daily at 04:15 UTC and retain its output for operational review.

The worker expires the Yeni Üye role after seven days, assigns Üye where absent, assigns Emektar at five years, and applies Emekli eligibility after at least six months of recorded moderation/support/writing team service and reaching Süper rank or higher. Service intervals are merged before counting so concurrent team roles do not double-count time. An Emekli assignment is removed if the member returns to an active staff role. The worker also writes closed-period weekly/monthly moderation summaries. If it has been offline, it catches up every closed report period since the first moderation event. It is safe to run more than once; assignments and report periods are idempotent.

## Category scoped permissions

The migration deliberately does not guess which forum categories should restrict Yeni Üye or where Bölüm Moderatörü should act. Configure those node-specific role rules in Yönetim Paneli → Kullanıcılar ve Erişim → Kullanıcı Yönetimi → forum bazlı izinler. Give Bölüm Moderatörü only the selected nodes and apply New Member denials only to the categories chosen by the site owner. Unconfigured nodes continue to follow the existing permission inheritance.

## Appeals and independent review policy

Members can submit one appeal for each appealable discipline action from Hesap → Disiplin kayıtlarım. The queue is `/moderation/appeals`; review is limited to Topluluk Yöneticisi and team chiefs through `moderation.appeal.review`. The original moderator cannot review their own decision. An accepted appeal revokes an active action and writes an audit event. Independent audit review/export remains assigned to Denetmen. Weekly and monthly summaries are stored by period and do not replace review of individual events, flags, or cases.

Support staff receive the forum-side support shortcut and node-scoped view/reply access for the `Yardım ve Destek` forum when that starter node exists. They do not receive support-ticket queue access or global role-level forum permissions. On custom forum trees, administrators can grant `forum.view` and `forum.post.create` to the `staff_support` group only on the chosen help forum using ACP → Community → Groups and access → Forum-based permissions.
