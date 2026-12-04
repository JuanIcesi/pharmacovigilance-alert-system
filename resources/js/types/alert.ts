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