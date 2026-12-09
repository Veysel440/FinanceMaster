/**
 * API tipleri. Elle yazılmaz: `docs/openapi.json` belgesinden üretilen `schema.d.ts`
 * dosyasından türetilir. Arka uç değişince:
 *
 *   php artisan api:openapi   (kökte)
 *   npm run api:types         (finance-master-frontend içinde)
 */
import type { components, paths } from "./schema";

type Schemas = components["schemas"];

/** Bir GET ucunun 200 yanıtındaki `data` alanının tipi. */
type DataOf<P extends keyof paths> = paths[P] extends {
    get: { responses: { 200: { content: { "application/json": { data: infer D } } } } };
}
    ? D
    : never;

/** Para tutarları kayıpsız ondalık metin olarak gelir, ör. "450.00". */
export type Money = string;

export type Category = Schemas["CategoryResource"];
export type Transaction = Schemas["TransactionResource"];
export type Budget = Schemas["BudgetResource"];
export type BudgetStatus = NonNullable<Budget["status"]>;
export type Goal = Schemas["GoalResource"];
export type GoalContribution = Schemas["GoalContributionResource"];
export type AppNotification = Schemas["NotificationResource"];
export type UserProfile = Schemas["UserResource"];
export type Account = Schemas["AccountResource"];
export type AccountType = Account["type"];
export type Transfer = Schemas["TransferResource"];
export type AuditEntry = Schemas["AuditLogResource"];
export type RecurringRule = Schemas["RecurringRuleResource"];
export type RecurringFrequency = RecurringRule["frequency"];
export type ImportPreview = Schemas["ImportPreviewResource"];
export type CategorySuggestion = Schemas["CategorySuggestionResource"];
export type RecurringSuggestion = Schemas["RecurringSuggestionResource"];
export type InflationProfile = Schemas["InflationResource"];
export type InflationGroup = InflationProfile["groups"][number];
export type InflationBudgetSuggestion = NonNullable<InflationProfile["plans"]>["budgets"][number];
export type CalendarMonth = Schemas["CalendarResource"];
export type CalendarDay = Schemas["CalendarDayResource"];
export type CalendarEvent = Schemas["CalendarEventResource"];
export type Forecast = Schemas["ForecastResource"];
export type ForecastPoint = Schemas["ForecastPointResource"];
export type ImportRow = Schemas["ImportRowResource"];
export type ImportTemplate = Schemas["ImportTemplateResource"];
export type SmsPreviewItem = Schemas["SmsPreviewItemResource"];
export type SmsPattern = Schemas["SmsPatternResource"];
export type CardOverview = Schemas["CardOverviewResource"];
export type InstallmentPlan = Schemas["InstallmentPlanResource"];
export type InstallmentStatus = InstallmentPlan["status"];
export type CardsData = DataOf<"/cards">;
export type TransactionRule = Schemas["TransactionRuleResource"];
export type RuleMatchType = TransactionRule["match_type"];
export type RuleApplyResult = Schemas["RuleApplyResultResource"];

export type Summary = Schemas["ReportSummaryResource"];
export type Trend = DataOf<"/reports/trend">;
export type CategoryBreakdown = DataOf<"/reports/category-breakdown">;
export type DailyExpenses = DataOf<"/reports/daily">;

export type { ApiError } from "./axios";
