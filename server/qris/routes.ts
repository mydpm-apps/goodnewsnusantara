import type { Express, Request, Response } from 'express';
import {
  generateDynamicQris,
  generateQrImageDataUrl,
  queryQrisStatus,
} from './briClient.js';
import {
  createTransaction,
  getTransaction,
  listTransactions,
  updateTransactionStatus,
} from './paymentStore.js';
import type { CreateQrisRequest, PaymentStatus, PaymentTransaction } from './types.js';

const MIN_AMOUNT_IDR = 1000;
const MAX_AMOUNT_IDR = 10_000_000; // Limit transaksi QRIS BRI Rp 10.000.000
const QRIS_TTL_MS = 15 * 60 * 1000; // 15 menit

function mapBriStatus(code?: string): PaymentStatus {
  switch (code) {
    case '00':
      return 'PAID';
    case '05':
    case '06':
      return 'FAILED';
    default:
      return 'PENDING';
  }
}

export function registerQrisRoutes(app: Express): void {
  // 1. Create Dynamic QRIS Transaction
  app.post('/api/payments/qris/create', async (req: Request, res: Response) => {
    try {
      const body = req.body as CreateQrisRequest;
      const amount = Number(body?.amount);

      if (!body?.type || !['donation', 'subscription', 'ad', 'product'].includes(body.type)) {
        return res.status(400).json({ error: 'Tipe pembayaran tidak valid (donation, subscription, ad, product).' });
      }
      if (!Number.isFinite(amount) || amount < MIN_AMOUNT_IDR || amount > MAX_AMOUNT_IDR) {
        return res.status(400).json({
          error: `Nominal harus antara Rp ${MIN_AMOUNT_IDR.toLocaleString('id-ID')} dan Rp ${MAX_AMOUNT_IDR.toLocaleString('id-ID')}.`,
        });
      }

      const partnerReferenceNo = `GNN${Date.now()}${Math.floor(Math.random() * 1000)
        .toString()
        .padStart(3, '0')}`;

      const generated = await generateDynamicQris({
        partnerReferenceNo,
        amount,
      });

      const qrImageDataUrl = await generateQrImageDataUrl(generated.qrContent);
      const now = new Date();
      const expiresAt = new Date(now.getTime() + QRIS_TTL_MS);

      const tx: PaymentTransaction = {
        partnerReferenceNo,
        referenceNo: generated.referenceNo,
        type: body.type,
        amount,
        currency: 'IDR',
        description: body.description || `Pembayaran ${body.type} GNN`,
        customerName: body.customerName,
        customerEmail: body.customerEmail,
        metadata: body.metadata,
        qrContent: generated.qrContent,
        qrImageDataUrl,
        status: 'PENDING',
        mode: generated.mode,
        createdAt: now.toISOString(),
        expiresAt: expiresAt.toISOString(),
        updatedAt: now.toISOString(),
      };

      createTransaction(tx);

      return res.status(201).json({
        success: true,
        transaction: tx,
        fallbackReason: generated.fallbackReason,
      });
    } catch (err) {
      console.error('[QRIS Create Error]', err);
      return res.status(500).json({ error: 'Gagal membuat transaksi QRIS.' });
    }
  });

  // 2. Check / Poll Transaction Status
  app.get('/api/payments/qris/status/:referenceNo', async (req: Request, res: Response) => {
    try {
      const { referenceNo } = req.params;
      let tx = getTransaction(referenceNo);
      if (!tx) {
        return res.status(404).json({ error: 'Transaksi tidak ditemukan.' });
      }

      // Check expiration if still PENDING
      if (tx.status === 'PENDING' && Date.now() > new Date(tx.expiresAt).getTime()) {
        tx = updateTransactionStatus(tx.referenceNo, 'EXPIRED') || tx;
      }

      // If still PENDING and in sandbox/production, query BRIAPI
      if (tx.status === 'PENDING' && tx.mode !== 'mock') {
        const briStatus = await queryQrisStatus(tx.referenceNo);
        if (briStatus) {
          const mapped = mapBriStatus(briStatus.latestTransactionStatus);
          if (mapped !== 'PENDING') {
            tx =
              updateTransactionStatus(tx.referenceNo, mapped, {
                paidTime: briStatus.paidTime,
                issuerName: briStatus.issuerName,
                issuerRrn: briStatus.issuerRrn,
              }) || tx;
          }
        }
      }

      return res.json({ success: true, transaction: tx });
    } catch (err) {
      console.error('[QRIS Status Error]', err);
      return res.status(500).json({ error: 'Gagal memeriksa status transaksi.' });
    }
  });

  // 3. List Recent Transactions
  app.get('/api/payments/qris/list', (_req: Request, res: Response) => {
    return res.json({ success: true, transactions: listTransactions(50) });
  });

  // 4. BRIAPI SNAP BI v1.1 Notification Webhook
  const handleBriNotify = (req: Request, res: Response) => {
    try {
      const payload = req.body as {
        originalReferenceNo?: string;
        originalPartnerReferenceNo?: string;
        latestTransactionStatus?: string;
        additionalInfo?: {
          reffId?: string;
          issuerName?: string;
          issuerRrn?: string;
        };
      };

      const ref = payload.originalReferenceNo || payload.originalPartnerReferenceNo;
      if (!ref) {
        return res.status(400).json({
          responseCode: '4005202',
          responseMessage: 'Invalid Mandatory Field originalReferenceNo',
        });
      }

      const status = mapBriStatus(payload.latestTransactionStatus);
      updateTransactionStatus(ref, status, {
        paidTime: new Date().toISOString(),
        issuerName: payload.additionalInfo?.issuerName,
        issuerRrn: payload.additionalInfo?.issuerRrn,
        rawCallback: payload,
      });

      return res.json({
        responseCode: '2005200',
        responseMessage: 'Successful',
        AdditionalInfo: {
          reffId: payload.additionalInfo?.reffId || '',
          issuerName: payload.additionalInfo?.issuerName || '',
          issuerRrn: payload.additionalInfo?.issuerRrn || '',
        },
      });
    } catch (err) {
      console.error('[QRIS Webhook Error]', err);
      return res.status(500).json({
        responseCode: '5005200',
        responseMessage: 'General Error',
      });
    }
  };

  app.post('/api/payments/qris/webhook', handleBriNotify);
  app.post('/snap/v1.1/qr/qr-mpm-notify', handleBriNotify);

  // 5. Simulate Payment (Mock/Sandbox testing)
  app.post('/api/payments/qris/simulate-pay/:referenceNo', (req: Request, res: Response) => {
    const { referenceNo } = req.params;
    const tx = getTransaction(referenceNo);
    if (!tx) {
      return res.status(404).json({ error: 'Transaksi tidak ditemukan.' });
    }
    if (tx.status === 'PAID') {
      return res.json({ success: true, transaction: tx });
    }
    if (tx.status === 'EXPIRED') {
      return res.status(400).json({ error: 'Transaksi sudah kedaluwarsa.' });
    }

    const updated = updateTransactionStatus(tx.referenceNo, 'PAID', {
      paidTime: new Date().toISOString(),
      issuerName: 'BRI BRImo (Mock)',
      issuerRrn: `RRN${Date.now().toString().slice(-9)}`,
    });

    return res.json({ success: true, transaction: updated });
  });
}
