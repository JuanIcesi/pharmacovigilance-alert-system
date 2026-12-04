export interface SendAlertRequest {
    order_id: number;
    lot: string;
}

export interface AlertResult {
    id: number;
    order_id: number;
    customer_id: number;
    lot_number: string;
    recipient_email: string;
    status: 'sent';
    sent_at: string;
}

export interface SendAlertResponse {
    message: string;
    data: AlertResult;
}

export interface SendBulkAlertRequest {
    order_ids: number[];
    lot: string;
}

export type BulkAlertStatus =
    | 'sent'
    | 'skipped'
    | 'unconfirmed'
    | 'invalid_recipient'
    | 'conflict';

export type AlertPersistenceStatus =
    | 'pending'
    | 'sent'
    | 'unconfirmed';

export interface SkippedAlertOrder {
    order_id: number;
    status: AlertPersistenceStatus;
}

export interface BulkAlertCustomerResult {
    customer_id: number;
    customer_name: string;
    recipient_email: string;
    order_ids: number[];
    skipped_orders: SkippedAlertOrder[];
    status: BulkAlertStatus;
}

export interface BulkAlertSummary {
    requested_orders: number;
    affected_customers: number;
    emails_sent: number;
    orders_sent: number;
    results: BulkAlertCustomerResult[];
}

export interface SendBulkAlertResponse {
    message: string;
    data: BulkAlertSummary;
}
