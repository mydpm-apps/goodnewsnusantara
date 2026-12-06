export type PaymentType = 'donation' | 'subscription' | 'ad' | 'product';

export type PaymentStatus = 'PENDING' | 'PAID' | 'EXPIRED' | 'FAILED';

export interface PaymentTransaction {
  partnerReferenceNo: string;
  referenceNo: string;
  type: PaymentType;
  amount: number;
  currency: 'IDR';
  description: string;
  customerName?: string;
  customerEmail?: string;
  metadata?: Record<string, unknown>;
  qrContent: string;
  qrImageDataUrl: string;
  status: PaymentStatus;
  mode: 'mock' | 'sandbox' | 'production';
  issuerName?: string;
  issuerRrn?: string;
  paidTime?: string;
  createdAt: string;
  expiresAt: string;
  updatedAt: string;
  rawCallback?: unknown;
}

export interface CreateQrisRequest {
  type: PaymentType;
  amount: number;
  description?: string;
  customerName?: string;
  customerEmail?: string;
  metadata?: Record<string, unknown>;
}
