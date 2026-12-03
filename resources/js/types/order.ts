
export interface Customer {
    id: number;
    name: string;
    email: string;
    phone: string | null;
}

export interface Medication {
    id: number;
    name: string;
    lot_number: string;
}

export interface AffectedMedication extends Medication {
    quantity: number;
}

export interface OrderItem {
    id: number;
    quantity: number;
    medication: Medication;
}

export interface OrderSearchResult {
    id: number;
    purchase_date: string;
    customer: Customer;
    affected_medications: AffectedMedication[];
}

export interface OrderDetail {
    id: number;
    purchase_date: string;
    customer: Customer;
    items: OrderItem[];
}

export interface OrderSearchFilters {
    lot: string;
    start_date?: string;
    end_date?: string;
    page?: number;
    per_page?: number;
}

export interface AppliedFilters {
    lot: string;
    start_date: string;
    end_date: string;
}

export interface PaginationMeta {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
}

export interface PaginationLinks {
    first: string | null;
    last: string | null;
    prev: string | null;
    next: string | null;
}

export interface OrderSearchResponse {
    data: OrderSearchResult[];
    links: PaginationLinks;
    meta: PaginationMeta;
    filters: AppliedFilters;
}

export interface ResourceResponse<T> {
    data: T;
}