import fs from 'fs';
import path from 'path';
import type { PaymentStatus, PaymentTransaction } from './types.js';

const DB_PATH = path.resolve(process.cwd(), 'gnn_payments_db.json');

function readDb(): PaymentTransaction[] {
  try {
    if (!fs.existsSync(DB_PATH)) {
      return [];
    }
    const raw = fs.readFileSync(DB_PATH, 'utf-8');
    if (!raw.trim()) return [];
    const parsed = JSON.parse(raw);
    return Array.isArray(parsed) ? parsed : [];
  } catch {
    return [];
  }
}

function writeDb(items: PaymentTransaction[]): void {
  fs.writeFileSync(DB_PATH, JSON.stringify(items, null, 2), 'utf-8');
}

export function createTransaction(tx: PaymentTransaction): PaymentTransaction {
  const items = readDb();
  items.unshift(tx);
  writeDb(items);
  return tx;
}

export function getTransaction(referenceOrPartnerNo: string): PaymentTransaction | undefined {
  const items = readDb();
  return items.find(
    (t) => t.referenceNo === referenceOrPartnerNo || t.partnerReferenceNo === referenceOrPartnerNo
  );
}

export function updateTransactionStatus(
  referenceOrPartnerNo: string,
  status: PaymentStatus,
  extra?: {
    paidTime?: string;
    issuerName?: string;
    issuerRrn?: string;
    rawCallback?: unknown;
  }
): PaymentTransaction | undefined {
  const items = readDb();
  const idx = items.findIndex(
    (t) => t.referenceNo === referenceOrPartnerNo || t.partnerReferenceNo === referenceOrPartnerNo
  );
  if (idx === -1) return undefined;

  // Idempotency: do not downgrade a PAID transaction
  if (items[idx].status === 'PAID' && status !== 'PAID') {
    return items[idx];
  }

  items[idx] = {
    ...items[idx],
    status,
    paidTime: extra?.paidTime ?? items[idx].paidTime,
    issuerName: extra?.issuerName ?? items[idx].issuerName,
    issuerRrn: extra?.issuerRrn ?? items[idx].issuerRrn,
    rawCallback: extra?.rawCallback ?? items[idx].rawCallback,
    updatedAt: new Date().toISOString(),
  };
  writeDb(items);
  return items[idx];
}

export function listTransactions(limit = 50): PaymentTransaction[] {
  return readDb().slice(0, limit);
}
