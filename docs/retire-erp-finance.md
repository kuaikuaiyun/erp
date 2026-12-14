# ERP 内置财务门户下线

适用于原来启用过 `caiwu` 的 ERP 部署。仅在 ERP 发布目录执行。保留 `/api/v1/finance-sync/*`、`/api/v1/uppay/ye-risk/*`、`/uppay`、支付中台和物流任务。

## 部署前

1. **最后一项迁移会永久删除 49 张旧业务表，无法通过回滚找回数据。** 发布前独立备份线上 ERP 数据库，包含门户、角色权限、队列和历史财务数据，核对备份并确认恢复方式。本机备份不能替代线上备份。检查订单表所在磁盘的可用空间，选择低峰期，在线移除生成列可能重建表。
2. 在部署平台、计划任务和进程管理器中，仅停止工作目录指向本 ERP 的旧 `finance:*` 命令、`queue:work finance_orders --queue=finance-orders` 和带 `ERP_FINANCE_SCHEDULER_ONLY=1` 的专用调度。等待正在执行的旧任务退出。不要停止常规 ERP 调度或 `finance-sync:publish`。
3. 完整发布代码并同步删除旧文件。覆盖上传会留下已删除的命令类和迁移。确保新配置、简繁转换字典和迁移文件均已发布。保留现有 `FINANCE_SYNC_*` 和 Uppay 配置。PayPal 的 CA 文件路径优先从 `PAYMENT_PAYPAL_RELAY_CA_BUNDLE` 读取，同时兼容 `FINANCE_RELAY_CA_BUNDLE`。

## 仅运行与下线有关的迁移

从 ERP 项目根目录执行。以下命令不会执行其他待处理的业务迁移。若常规发布已执行这些迁移，无需重复执行。

```sh
php artisan config:clear
php artisan route:clear
php artisan view:clear
php artisan migrate --force --path=database/migrations/2026_12_10_000005_disable_erp_finance_portal.php --path=database/migrations/2026_12_14_000001_retire_erp_finance_portal.php --path=database/migrations/2026_12_14_000003_clean_logistics_order_indexes.php --path=database/migrations/2026_12_14_000004_drop_retired_erp_finance_tables.php
php artisan queue:restart
```

按原部署方式重建所需缓存，重载常驻 PHP 进程。多节点要分别更新代码和缓存，数据库迁移只需执行一次。不要清空共享队列或全部应用缓存。

- 仅移除 `caiwu`、相关菜单授权和 `finance.view`、`finance.manage` 权限，保留审核日志。待执行及失败任务仅清理 `finance-orders` 中的 `App\Jobs\SyncFinancePayPalOrders`。
- 新迁移 `000004` 按明确的表名清单删除旧业务表，兼容原名和上次归档的 `retired_erp_` 前缀。已经执行归档迁移的环境无需恢复原名。缺失的表会跳过。同一张表的原名和归档名同时存在时，迁移在删表前停止，需核对两份数据。旧门户的 `finance_sync_logs`、`finance_sync_pages` 在删除范围内。同步服务的 `finance_sync_pending`、`finance_sync_records`、`finance_sync_state` 及 `fs_*` 触发器全部保留。
- 物流账单号和网关订单号保留索引。MySQL 在线修改若因锁等待超时或不支持在线 DDL 失败，检查长事务、数据库版本及维护窗口后重试，不要强行移除同步触发器。
- MySQL 的删表操作会独立提交。若执行中断，排查原因后可再次运行同一迁移。恢复旧业务数据需使用备份，完整回退需配套旧版本和数据库备份。

## 验收与日志定位

- `php artisan route:list --path=finance` 应保留财务同步接口，旧门户路由应消失。`php artisan route:list --path=uppay` 应显示风控页面和接收接口。
- `php artisan schedule:list` 应保留 `finance-sync:publish`，不再出现旧 `finance:*` 或 `finance_orders` 工作进程。确认实际开关和发布进度符合原环境配置。
- 查看新时间段的 ERP 日志。若仍报旧命令不存在，检查计划任务工作目录和进程管理器。若出现旧控制器或任务类找不到，核对各节点缓存和队列进程加载的代码版本。含 `finance_sync.request` 的 INFO 日志属于保留的同步接口。
- 若日志提示 `assistant_domain_stores.region` 缺失，另行核对地区功能的两项迁移。地区字段应先于对应的同步触发器上线。
