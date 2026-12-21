# مصفوفة قبول الصلاحيات والمسارات — STOCKMIND Phase 06

احتُسبت المفاتيح من `backend/config/permissions.php` بأدوار `UserRole`. **أ** افتراضية، **خ** أقصى السقف اختياريًا، و**—** خارج مجموعة الدور. القيم تخص السجل. يطبّق Laravel السحب والمنح الفعليين، وصلاحية الجلسة والحساب والشركة والاشتراك، ونطاق المستودعات؛ ويشترط التنبؤ والمساعد استحقاق الخطة الخاص بكل منهما.

| المفتاح | المنصة | الشركة | مدير المستودع | موظف المستودع | مسؤول المشتريات |
| --- | --- | --- | --- | --- | --- |
| `platform.dashboard.view` | أ | — | — | — | — |
| `platform.companies.view` | أ | — | — | — | — |
| `platform.companies.approve` | أ | — | — | — | — |
| `platform.companies.reject` | أ | — | — | — | — |
| `platform.companies.suspend` | أ | — | — | — | — |
| `platform.companies.reactivate` | أ | — | — | — | — |
| `platform.users.view` | أ | — | — | — | — |
| `platform.users.manage` | أ | — | — | — | — |
| `platform.plans.view` | أ | — | — | — | — |
| `platform.plans.manage` | أ | — | — | — | — |
| `platform.subscriptions.view` | أ | — | — | — | — |
| `platform.subscriptions.manage` | أ | — | — | — | — |
| `platform.payments.view` | أ | — | — | — | — |
| `platform.notifications.view` | أ | — | — | — | — |
| `platform.profile.manage` | أ | — | — | — | — |
| `company.dashboard.view` | — | أ | أ | أ | أ |
| `company.employees.view` | — | أ | — | — | — |
| `company.employees.manage` | — | أ | — | — | — |
| `company.permissions.manage` | — | أ | — | — | — |
| `company.warehouses.view` | — | أ | أ | أ | أ |
| `company.warehouses.manage` | — | أ | أ | — | — |
| `company.categories.view` | — | أ | أ | أ | أ |
| `company.categories.manage` | — | أ | — | — | — |
| `company.parts.view` | — | أ | أ | أ | أ |
| `company.parts.manage` | — | أ | — | — | — |
| `company.suppliers.view` | — | أ | — | — | أ |
| `company.suppliers.manage` | — | أ | — | — | أ |
| `company.inventory.view` | — | أ | أ | أ | أ |
| `company.inventory.receive` | — | أ | أ | أ | — |
| `company.inventory.issue` | — | أ | أ | أ | — |
| `company.inventory.transfer` | — | أ | أ | — | — |
| `company.inventory.adjust` | — | أ | أ | — | — |
| `company.purchase_orders.view` | — | أ | أ | — | أ |
| `company.purchase_orders.create` | — | أ | — | — | أ |
| `company.purchase_orders.approve` | — | أ | — | — | — |
| `company.purchase_orders.manage` | — | أ | — | — | خ |
| `company.shipments.view` | — | أ | أ | أ | أ |
| `company.shipments.receive` | — | أ | أ | أ | — |
| `company.shipments.confirm` | — | أ | أ | — | — |
| `company.reports.view` | — | أ | أ | خ | خ |
| `company.forecasting.view` | — | أ | خ | — | أ |
| `company.ai.use` | — | أ | خ | — | — |
| `company.notifications.view` | — | أ | أ | أ | أ |
| `company.subscription.view` | — | أ | — | — | — |
| `company.subscription.manage` | — | أ | — | — | — |
| `company.settings.manage` | — | أ | — | — | — |

| الدور | افتراضي | السقف | آلية الوصول |
| --- | ---: | ---: | --- |
| Super Admin | 15 | 15 | مستوى المنصة |
| Company Admin | 31 | 31 | الشركة الحالية |
| Warehouse Manager | 16 | 18 | الشركة الحالية والمستودعات النشطة المعيّنة |
| Warehouse Employee | 10 | 11 | الشركة الحالية والمستودعات النشطة المعيّنة |
| Purchasing Officer | 12 | 14 | الشركة الحالية والمستودعات النشطة المعيّنة |

## المسار والإجراء

جميع مفاتيح الشركة في القسم التالي مسبوقة بـ `company.`. حالة الحساب وتغيير كلمة المرور يبقيان ضمن إجراءات الحساب الذاتية. المسارات التشغيلية تحتاج جلسة شركة وحسابًا وشركة نشطين واشتراكًا تشغيليًا وإنهاء تغيير كلمة المرور عند فرضه.

| المساحة وعائلة المسارات | الأدوار المقبولة افتراضيًا | التفويض والإجراء الإضافي |
| --- | --- | --- |
| `/platform/*` و`/api/platform/*` | Super Admin | مفاتيح `platform.*` أعلاه تفصل عرض اللوحة والشركات والمستخدمين والخطط والاشتراكات والمدفوعات والإشعارات والملف وإجراءاتها. مسار الشركة يوجّه صاحب جلسة المنصة إلى مساحة المنصة. |
| `/company/dashboard`، `GET /api/company/workspace-access` | أدوار الشركة الأربعة | `dashboard.view` لعرض اللوحة. لوحة الإدارة الكاملة لمسؤول الشركة، ولوحة موظفين بملخص `inventory.view` وقائمة النطاق عند السماح. لقطة الوصول مقروءة من الجلسة نفسها وقت القيود أيضًا. |
| `/company/employees/*` وواجهات الموظفين والصلاحيات والتعيين | Company Admin | `employees.view` للقراءة، `employees.manage` للتعديل والتعيين والحالة وكلمة المرور، `permissions.manage` للتجاوزات المشروعة. |
| `/company/warehouses/*` وطوابقه ورفوفه | أدوار الشركة الأربعة | `warehouses.view` للقراءة، مع نطاق الموظف. `warehouses.manage` لمدير معيّن يحرر المستودع والطوابق والرفوف، وإنشاء المستودع وتفعيل أو تعطيل الجذر لدى مسؤول الشركة. |
| `/company/categories/*` و`/company/parts/*` وصور المنتجات الخاصة | أدوار الشركة الأربعة | `categories.view` و`parts.view` مستقلان، وتشترط الصورة صلاحية القطعة والشركة. مفاتيح الإدارة لمسؤول الشركة. يقتصر الموظفون على الكتالوج النشط وفق سياسة العرض. |
| `/company/suppliers/*` وعلاقات المورد والقطعة | Company Admin، Purchasing Officer | `suppliers.view` للقراءة، و`suppliers.manage` للإدارة. علاقات القطع تضيف `parts.view` في مسارات القراءة والكتابة. نموذج تعديل المورد في React يحتاج صلاحية القراءة لتحميل السجل. |
| `/company/inventory/*` وملخص الرصيد والحركات | أدوار الشركة الأربعة | `inventory.view` والاعتماد على كل طرف ظاهر من الحركة. `inventory.receive` و`inventory.issue` لمسؤول الشركة والمدير والموظف. التحويل بـ `inventory.transfer` والافتتاح والتعديل بـ `inventory.adjust` لدى المسؤول والمدير. |
| `/company/purchase-orders/*` | Company Admin، Warehouse Manager، Purchasing Officer | `purchase_orders.view` للقراءة. `purchase_orders.create` للمسودة وإرسالها ضمن الملكية. `purchase_orders.manage` لتعديل المسودة وترحيل المعتمد وإلغاء الحالات المفتوحة ضمن قواعدها. `purchase_orders.approve` لمسؤول الشركة فقط. |
| `/company/shipments/*` و`GET /api/company/shipments/{shipment}/worksheet` | أدوار الشركة الأربعة للقراءة | `shipments.view` ونطاق الطلب والتخصيصات. `shipments.receive` إضافةً للعرض للنموذج المقيّد والوصول والفحص والتوزيع والإلغاء. `shipments.confirm` إضافة للعرض للتأكيد لدى المسؤول والمدير. |
| `/company/intelligence` و`/api/company/inventory-intelligence/warehouses/*` | المسؤول والمدير للتقارير. المسؤول ومسؤول المشتريات للتنبؤ عند الاستحقاق | التقارير تحتاج `inventory.view` و`reports.view`. التنبؤ والإعدادات تحتاج `forecasting.view` واستحقاق الخطة. التوصية تضيف `purchase_orders.view` و`suppliers.view`. يحتاج نموذج React قراءات المحددات. تغيير الإعدادات يحتاج `settings.manage`. |
| `/company/ai/*` وواجهات المحادثة | Company Admin عند استحقاق الخطة. Warehouse Manager بمنح اختياري | `ai.use` واستحقاق الخطة وملكية المحادثة. موضوعات التنبؤ والتوصية تضيف صلاحيات البيانات والاستحقاق المرتبط كما تطبقه خدمات القراءة. |
| `/company/notifications` وواجهات الإشعار | أدوار الشركة الأربعة | `notifications.view` مع ملكية المستلم والشركة، وعزل تنبيهات المخزون المقيدة. |
| `/company/subscription*` و`/company/payments/*` و`/company/settings` و`/company/profile` | Company Admin | `subscription.view` لعرض الفوترة، `subscription.manage` للعمليات المصرح بها، و`settings.manage` لإعدادات الشركة. الموظفون يستخدمون حالة الحساب وتغيير كلمة المرور. |

## أثر اختبارات القبول

- أثبت `PermissionRegistryTest` الفصل بين المجموعتين والسقوف. أثبتت `PermissionOverridesTest` و`CompanyApiTest` أن التجاوزات الممنوعة والصفوف غير الصحيحة لا تمنح امتيازًا وتظل حالة الموظف والتعيين مؤثرة بعد تغيّر الدور.
- أثبتت `WarehouseApiTest` و`CatalogApiTest` و`BilingualPartImageTest` تفويض المواقع والكتالوج والمورد والصورة. غطّت `InventoryReadApiTest` طرفي التحويل والرصيد والملخص، وغطّت اختبارات كتابة المخزون الرفض وإعادة التشغيل والتراجع.
- أثبتت `PurchaseOrderApiTest` و`ShipmentApiTest` الملكية والحالات والكمية، والعزل والرفض المباشر، والحقول المتداخلة المقيدة، وحركة مخزون واحدة عند إعادة التأكيد. أثبتت اختبارات التنبؤ والمساعد حدود الخطة والصلاحيات وملكية المحادثة.
- توجد حالة كل مجموعة في [تقرير المرحلة 06](employee-workspaces-phase-06-report.md)، مع بيانات Chrome واختبارات التزامن والإصلاحات.
