/** Backend API Resource'larının frontend karşılıkları. */

export type Category = { id: number; name: string; is_default: boolean };

export type Transaction = {
    id: number;
    category: string | null;
    category_id: number;
    type: "income" | "expense";
    amount: number;
    date: string;
    description: string | null;
};

export type BudgetStatus = {
    status: "ok" | "exceeded" | "error";
    spent: number;
    remaining: number;
    message: string;
};

export type Budget = {
    id: number;
    category: string | null;
    category_id: number;
    amount: string | number;
    month: string; // YYYY-MM
    status: BudgetStatus | null;
};

export type Goal = {
    id: number;
    title: string;
    target_amount: number;
    current_amount: number;
    end_date: string;
    progress: number;
    status: "completed" | "ongoing";
};

export type Summary = { income: number; expense: number; balance: number };

export type Trend = { labels: string[]; income: number[]; expense: number[] };

export type CategoryBreakdown = { labels: string[]; data: number[] };

export type AppNotification = {
    id: string;
    title: string;
    body: string;
    read: boolean;
    created_at: string;
};
