import crypto from 'crypto';
import QRCode from 'qrcode';

export type BriMode = 'mock' | 'sandbox' | 'production';

interface BriConfig {
  mode: BriMode;
  baseUrl: string;
  clientId: string;
  clientSecret: string;
  partnerId: string;
  channelId: string;
  merchantId: string;
  terminalId: string;
}

function getConfig(): BriConfig {
  const modeEnv = (process.env.BRI_QRIS_MODE || 'mock').toLowerCase();
  const mode: BriMode =
    modeEnv === 'production' ? 'production' : modeEnv === 'sandbox' ? 'sandbox' : 'mock';

  return {
    mode,
    baseUrl:
      process.env.BRI_BASE_URL ||
      (mode === 'production'
        ? 'https://partner.api.bri.co.id'
        : 'https://sandbox.partner.api.bri.co.id'),
    clientId: process.env.BRI_CLIENT_ID || '',
    clientSecret: process.env.BRI_CLIENT_SECRET || '',
    partnerId: process.env.BRI_PARTNER_ID || process.env.BRI_CLIENT_ID || '',
    channelId: process.env.BRI_CHANNEL_ID || '95221',
    merchantId: process.env.BRI_MERCHANT_ID || '00007100010926',
    terminalId: process.env.BRI_TERMINAL_ID || '213141251124',
  };
}

let cachedToken: { token: string; expiresAt: number } | null = null;

function formatBriTimestamp(date = new Date()): string {
  // ISO8601 with +07:00 offset
  const tzOffsetMs = 7 * 60 * 60 * 1000;
  const local = new Date(date.getTime() + tzOffsetMs);
  return local.toISOString().replace('Z', '+07:00');
}

function buildSymmetricSignature(
  httpMethod: string,
  relativePath: string,
  accessToken: string,
  body: unknown,
  timestamp: string,
  clientSecret: string
): string {
  const minifiedBody = JSON.stringify(body);
  const bodyHash = crypto.createHash('sha256').update(minifiedBody).digest('hex').toLowerCase();
  const stringToSign = `${httpMethod.toUpperCase()}:${relativePath}:${accessToken}:${bodyHash}:${timestamp}`;
  return crypto.createHmac('sha512', clientSecret).update(stringToSign).digest('base64');
}

export async function getAccessToken(): Promise<string> {
  const cfg = getConfig();
  if (cfg.mode === 'mock' || !cfg.clientId || !cfg.clientSecret) {
    return 'mock-access-token';
  }

  if (cachedToken && Date.now() < cachedToken.expiresAt - 60_000) {
    return cachedToken.token;
  }

  const url = `${cfg.baseUrl}/oauth/client_credential/accesstoken?grant_type=client_credentials`;
  const form = new URLSearchParams({
    client_id: cfg.clientId,
    client_secret: cfg.clientSecret,
  });

  const res = await fetch(url, {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: form.toString(),
  });

  if (!res.ok) {
    const text = await res.text();
    throw new Error(`BRI OAuth failed (${res.status}): ${text}`);
  }

  const data = (await res.json()) as { access_token?: string; expires_in?: string | number };
  if (!data.access_token) {
    throw new Error('BRI OAuth response missing access_token');
  }

  const expiresInSec = Number(data.expires_in || 900);
  cachedToken = {
    token: data.access_token,
    expiresAt: Date.now() + expiresInSec * 1000,
  };
  return cachedToken.token;
}

function buildMockQrisString(partnerReferenceNo: string, amount: number, merchantId: string): string {
  const amtStr = amount.toFixed(0);
  const amtTag = `54${String(amtStr.length).padStart(2, '0')}${amtStr}`;
  const refTag = `05${String(partnerReferenceNo.length).padStart(2, '0')}${partnerReferenceNo}`;
  return `00020101021226610014ID.CO.BRI.WWW0118936000020${merchantId.slice(-11)}0215${refTag}520459995303360${amtTag}5802ID5912GNN MEDIA ID6013JAKARTA PUSAT6105102106304MOCK`;
}

export async function generateQrImageDataUrl(qrContent: string): Promise<string> {
  return QRCode.toDataURL(qrContent, {
    width: 320,
    margin: 2,
    color: {
      dark: '#0f172a',
      light: '#ffffff',
    },
  });
}

export async function generateDynamicQris(params: {
  partnerReferenceNo: string;
  amount: number;
}): Promise<{
  qrContent: string;
  referenceNo: string;
  mode: BriMode;
  fallbackReason?: string;
}> {
  const cfg = getConfig();
  const amountValue = params.amount.toFixed(2);

  if (cfg.mode === 'mock' || !cfg.clientId || !cfg.clientSecret) {
    return {
      qrContent: buildMockQrisString(params.partnerReferenceNo, params.amount, cfg.merchantId),
      referenceNo: `MOCK${Date.now().toString().slice(-8)}`,
      mode: 'mock',
    };
  }

  const relativePath = '/snap/v1.1/qr/qr-mpm-generate';
  const timestamp = formatBriTimestamp();
  const externalId = `${Date.now()}${Math.floor(Math.random() * 1000)}`.slice(0, 16);
  const body = {
    partnerReferenceNo: params.partnerReferenceNo,
    amount: {
      value: amountValue,
      currency: 'IDR',
    },
    merchantId: cfg.merchantId,
    terminalId: cfg.terminalId,
  };

  try {
    const token = await getAccessToken();
    const signature = buildSymmetricSignature(
      'POST',
      relativePath,
      token,
      body,
      timestamp,
      cfg.clientSecret
    );

    const res = await fetch(`${cfg.baseUrl}${relativePath}`, {
      method: 'POST',
      headers: {
        Authorization: `Bearer ${token}`,
        'X-TIMESTAMP': timestamp,
        'X-SIGNATURE': signature,
        'Content-Type': 'application/json',
        'X-PARTNER-ID': cfg.partnerId,
        'CHANNEL-ID': cfg.channelId,
        'X-EXTERNAL-ID': externalId,
      },
      body: JSON.stringify(body),
    });

    const data = (await res.json()) as {
      responseCode?: string;
      responseMessage?: string;
      qrContent?: string;
      referenceNo?: string;
    };

    if (!res.ok || data.responseCode !== '2004700' || !data.qrContent) {
      throw new Error(
        `BRI Generate QR error (${res.status}): ${data.responseCode || ''} ${data.responseMessage || JSON.stringify(data)}`
      );
    }

    return {
      qrContent: data.qrContent,
      referenceNo: data.referenceNo || params.partnerReferenceNo,
      mode: cfg.mode,
    };
  } catch (err) {
    const reason = err instanceof Error ? err.message : String(err);
    console.warn(`[BRI QRIS] Falling back to mock QRIS due to sandbox/network error: ${reason}`);
    return {
      qrContent: buildMockQrisString(params.partnerReferenceNo, params.amount, cfg.merchantId),
      referenceNo: `MOCK${Date.now().toString().slice(-8)}`,
      mode: 'mock',
      fallbackReason: reason,
    };
  }
}

export async function queryQrisStatus(originalReferenceNo: string): Promise<{
  latestTransactionStatus: string;
  transactionStatusDesc?: string;
  paidTime?: string;
  issuerName?: string;
  issuerRrn?: string;
} | null> {
  const cfg = getConfig();
  if (cfg.mode === 'mock' || !cfg.clientId || !cfg.clientSecret || originalReferenceNo.startsWith('MOCK')) {
    return null;
  }

  const relativePath = '/snap/v1.1/qr/qr-mpm-query';
  const timestamp = formatBriTimestamp();
  const externalId = `${Date.now()}${Math.floor(Math.random() * 1000)}`.slice(0, 16);
  const body = {
    originalReferenceNo,
    serviceCode: '47',
    additionalInfo: {
      terminalId: cfg.terminalId,
    },
  };

  try {
    const token = await getAccessToken();
    const signature = buildSymmetricSignature(
      'POST',
      relativePath,
      token,
      body,
      timestamp,
      cfg.clientSecret
    );

    const res = await fetch(`${cfg.baseUrl}${relativePath}`, {
      method: 'POST',
      headers: {
        Authorization: `Bearer ${token}`,
        'X-TIMESTAMP': timestamp,
        'X-SIGNATURE': signature,
        'Content-Type': 'application/json',
        'X-PARTNER-ID': cfg.partnerId,
        'CHANNEL-ID': cfg.channelId,
        'X-EXTERNAL-ID': externalId,
      },
      body: JSON.stringify(body),
    });

    const data = (await res.json()) as {
      responseCode?: string;
      latestTransactionStatus?: string;
      transactionStatusDesc?: string;
      paidTime?: string;
      additionalInfo?: {
        issuerName?: string;
        issuerRrn?: string;
      };
    };

    if (!res.ok || !data.latestTransactionStatus) {
      return null;
    }

    return {
      latestTransactionStatus: data.latestTransactionStatus,
      transactionStatusDesc: data.transactionStatusDesc,
      paidTime: data.paidTime,
      issuerName: data.additionalInfo?.issuerName,
      issuerRrn: data.additionalInfo?.issuerRrn,
    };
  } catch {
    return null;
  }
}
