/** API tipleri `docs/openapi.json` belgesinden üretilir (ADR 0010); elle yazılmaz. */
import type { components, paths } from "@shared/api/schema";

type Schemas = components["schemas"];
type DataOf<P extends keyof paths> = paths[P] extends {
    get: { responses: { 200: { content: { "application/json": { data: infer D } } } } };
}
    ? D
    : never;

export type Account = Schemas["AccountResource"];
export type Budget = Schemas["BudgetResource"];
export type CalendarDay = Schemas["CalendarDayResource"];
export type CalendarEvent = Schemas["CalendarEventResource"];
export type CalendarMonth = Schemas["CalendarResource"];
export type CardOverview = Schemas["CardOverviewResource"];
export type CardsData = DataOf<"/cards">;
export type Category = Schemas["CategoryResource"];
export type CategorySuggestion = Schemas["CategorySuggestionResource"];
export type Forecast = Schemas["ForecastResource"];
export type Goal = Schemas["GoalResource"];
export type GoalContribution = Schemas["GoalContributionResource"];
export type InstallmentPlan = Schemas["InstallmentPlanResource"];
export type ItemKind = Schemas["ItemKind"];
export type Loan = Schemas["LoanResource"];
export type LoanTotal = Schemas["LoanTotalResource"];
export type MarketRate = Schemas["MarketRateResource"];
export type MarketSymbol = Schemas["MarketSymbol"];
export type NetWorth = Schemas["NetWorthResource"];
export type NetWorthItem = Schemas["NetWorthItemResource"];
export type NetWorthPosition = Schemas["NetWorthPositionResource"];
export type PersonalDebt = Schemas["PersonalDebtResource"];
export type PersonalDebtTotal = Schemas["PersonalDebtTotalResource"];
export type Portfolio = Schemas["PortfolioResource"];
export type PortfolioTrade = Schemas["PortfolioTradeResource"];
export type RecurringPending = Schemas["RecurringPendingResource"];
export type RecurringRule = Schemas["RecurringRuleResource"];
export type RecurringSuggestion = Schemas["RecurringSuggestionResource"];
export type Summary = Schemas["ReportSummaryResource"];
export type Transaction = Schemas["TransactionResource"];
export type Trend = DataOf<"/reports/trend">;
export type User = Schemas["UserResource"];
export type CategoryBreakdown = DataOf<"/reports/category-breakdown">;
export type DemoStatus = DataOf<"/demo">;
export type PageMeta = { current_page: number; last_page: number; per_page: number; total: number };
