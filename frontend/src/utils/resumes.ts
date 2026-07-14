import type { ResumeScanStatus } from '@/types/applications'

export const resumeScanLabels: Record<ResumeScanStatus, string> = {
  pending: 'Varnostni pregled poteka',
  clean: 'Varnostno preverjen',
  infected: 'Nevarna datoteka',
  error: 'Pregled ni uspel',
}

export const resumeScanClasses: Record<ResumeScanStatus, string> = {
  pending: 'bg-amber-50 text-amber-800',
  clean: 'bg-emerald-50 text-emerald-700',
  infected: 'bg-rose-50 text-rose-700',
  error: 'bg-orange-50 text-orange-800',
}

export const resumeScanDescriptions: Record<ResumeScanStatus, string> = {
  pending: 'Datoteko preverjamo. Prijava in prenos bosta omogočena po uspešnem pregledu.',
  clean: 'Datoteka je preverjena in pripravljena za prijave ter varen prenos.',
  infected: 'Datoteka je bila prepoznana kot nevarna. Izbrišite jo in naložite nov dokument.',
  error:
    'Varnostni pregled ni uspel in bo samodejno ponovljen. Za zdaj datoteke ni mogoče uporabiti.',
}
