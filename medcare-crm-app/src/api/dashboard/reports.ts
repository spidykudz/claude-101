import { apiRequest } from '../jwt';

export interface DoctorRevenue {
  doctor: string;
  billed: number;
  collected: number;
  invoices: string[];
}

/** Response of GET /reports/revenue (ReportManager::revenueByDoctor() in migrated/classes/ReportManager.php). */
export interface RevenueReport {
  total_billed: number;
  total_collected: number;
  outstanding: number;
  doctors: DoctorRevenue[];
}

export interface RevenueReportParams {
  /** Both dates or neither, as YYYY-MM-DD. */
  from?: string;
  to?: string;
}

/** GET /reports/revenue?from=&to= */
export async function getRevenueReport(params: RevenueReportParams = {}): Promise<RevenueReport> {
  if ((params.from ?? '') === '' !== ((params.to ?? '') === '')) {
    throw new Error('Give both from and to, or neither.');
  }

  const response = await apiRequest<{ data: RevenueReport }>('/reports/revenue', {
    query: { from: params.from, to: params.to },
  });
  return response.data;
}
