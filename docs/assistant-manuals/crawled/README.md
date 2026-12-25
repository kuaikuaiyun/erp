# 官网教程抓取文件与对应关系

来源目录：[助理教程](https://www.kuaiyun888.com/blog/assistant-tutorials.html)

## 8 个教程与 HTML 对应关系

| 教程菜单 | 对应 HTML |
| --- | --- |
| Shopify 全流程教程 | `shopify-guide.html`，导航壳；正文由下面 4 个子页面组成 |
| Shopify 下店 | `shopify-store-guide.html` |
| 通途与 ERP | `shopify-erp-guide.html` |
| 快云数据 | `shopify-kuaiyun-data-guide.html` |
| Shopify 支付 | `shopify-payment-guide.html` |
| SHOPLINE 下店操作教程 | `shopline-store-guide.html` |
| 各平台支付绑定 | `payment-binding-guide.html` |
| 创建 XShoppy 店 | `xshoppy-store-guide.html` |
| 域名系统录入教程 | `domain-system-entry-guide.html` |
| starsass轮询系统新增新PP接入教程 | `starsass-paypal-onboarding-guide.html` |
| AppLovin 下店后分配使用人前操作事项 | `applovin-pre-assignment-checklist.html` |
| Apple Pay 域名绑定与验证 | `apple-pay-domain-verification-guide.html` |

`shopify-store-guide.html` 页面内部还有三个部分链接，上传到助理系统时请按下面顺序分别创建 3 篇手册，目录卡片就是这 3 个入口。

1. `shopify-store-guide.html`，标题填写“Shopify 下店教程”
2. `shopify-payment-guide.html`，标题填写“Shopify 支付教程”
3. `shopify-erp-guide.html`，标题填写“通途与 ERP 教程”

原页面中的第 2、3 部分链接已改为上述实际文件名。`shopify-guide.html` 是官网的导航壳，必须和 4 个 Shopify 子页面放在同一目录直接打开。助理系统当前按单个 HTML 手册保存，上传导航壳不会自动把相邻的 3 个 HTML 一起导入，因此系统内建议上传这 3 个子页面。若需要完全保留官网顶部导航和页面间跳转，需要把它们合并成一个 HTML 后再上传。

注意：助理系统当前限制单个 HTML 文件不超过 5MB。`starsass-paypal-onboarding-guide.html`、`shopify-payment-guide.html` 等原始文件超过限制，需要先压缩图片或清理内嵌资源。
