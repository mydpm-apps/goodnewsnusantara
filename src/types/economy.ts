export type WalletTxType =
  | 'topup'
  | 'buy_points'
  | 'gift_sent'
  | 'gift_received'
  | 'subscription_charge';

export type WalletTxStatus = 'PENDING' | 'COMPLETED' | 'REJECTED';

export type SubscriptionScope = 'account' | 'content';

export type SubscriptionStatus = 'ACTIVE' | 'CANCELED_AT_PERIOD_END' | 'EXPIRED';

export interface UserWallet {
  userId: string;
  balanceIdr: number;
  points: number;
  hasPin: boolean;
  updatedAt: string;
}

export interface WalletTransaction {
  id: string;
  userId: string;
  type: WalletTxType;
  amountIdr?: number;
  amountPoints?: number;
  status: WalletTxStatus;
  referenceId?: string;
  proofUrl?: string;
  note?: string;
  createdAt: string;
}

export interface GiftItem {
  id: string;
  name: string;
  icon: string;
  points: number;
  valueIdr: number;
}

export interface CreatorPlan {
  creatorId: string;
  scope: SubscriptionScope;
  monthlyPriceIdr: number;
  title: string;
  description: string;
  isActive: boolean;
  updatedAt: string;
}

export interface BillingHistoryEntry {
  date: string;
  amountIdr: number;
  status: 'PAID' | 'FAILED';
  note?: string;
}

export interface SubscriptionRecord {
  id: string;
  subscriberId: string;
  creatorId: string;
  scope: SubscriptionScope;
  monthlyPriceIdr: number;
  status: SubscriptionStatus;
  startedAt: string;
  currentPeriodStart: string;
  currentPeriodEnd: string;
  nextBillingAt?: string;
  canceledAt?: string;
  billingHistory: BillingHistoryEntry[];
}
