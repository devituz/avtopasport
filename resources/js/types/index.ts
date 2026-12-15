// Backend DTO tiplari (ARCHITECTURE §9). Manba: App\Http\Resources\VisitResource, VehiclePublicResource.

export type TrustLevel = 'high' | 'medium' | 'low';

export type VisitStatus = 'draft' | 'submitted' | 'confirmed' | 'disputed';

export type TrustFlag =
    | 'workshop_unverified'
    | 'workshop_blocked'
    | 'self_confirmed'
    | 'not_confirmed'
    | 'no_owner_ack'
    | 'no_evidence'
    | 'entered_late'
    | 'odometer_anomaly'
    | 'open_dispute'
    | 'dispute_rejected'
    | 'dispute_upheld'
    | 'corrected';

export interface Trust {
    score: number;
    level: TrustLevel;
    level_label?: string;
    flags: (TrustFlag | string)[];
}

export interface VisitItem {
    category: string;
    category_label: string;
    action: string;
    action_label: string;
    description: string;
    part_name: string | null;
    // faqat owner varianti
    part_number?: string | null;
    quantity?: number;
    /** Birlik narxi (eski kalit; `unit_price` bilan bir xil). */
    price?: number | null;
    unit_price?: number | null;
    /** Soni × birlik narxi. */
    line_total?: number | null;
}

export interface VisitEvidence {
    public_id: string;
    type: 'photo' | 'receipt' | 'document';
    type_label?: string;
    is_image?: boolean;
    url: string | null;
    // faqat owner varianti
    original_name?: string;
    size?: number;
}

export interface VisitDispute {
    public_id: string;
    status: 'open' | 'workshop_responded' | 'upheld' | 'rejected';
    status_label: string;
    is_open: boolean;
    /** null — e'tirozni oldingi egasi bildirgan (FR-3.6: matni yangi egaga ko'rsatilmaydi). */
    reason: string | null;
    opened_by_previous_owner?: boolean;
    workshop_response: string | null;
    resolution_note: string | null;
    created_at: string | null;
}

export interface Visit {
    public_id: string;
    visit_date: string; // YYYY-MM-DD
    odometer_km: number;
    status: VisitStatus;
    status_label?: string;
    workshop: {
        name: string | null;
        city: string | null;
        verified: boolean;
        blocked?: boolean;
        slug?: string | null;
        address?: string | null;
        phone?: string | null;
        phone_display?: string | null;
        map_url?: string | null;
        confirmed_visits?: number;
        contact_url?: string | null;
    };
    mechanic_name: string | null;
    confirmed_by_name?: string | null;
    items: VisitItem[];
    evidence: VisitEvidence[];
    trust: Trust;
    owner_ack: boolean;
    disputed: boolean;
    odometer_anomaly?: boolean;
    entered_late?: boolean;
    is_correction: boolean;
    amends?: string | null;
    corrected_by?: string | null;
    entered_at: string | null; // ISO 8601
    confirmed_at?: string | null;
    // faqat owner varianti
    workshop_note?: string | null;
    owner_note?: string | null;
    owner_ack_at?: string | null;
    can_acknowledge?: boolean;
    self_confirmed?: boolean;
    total_price?: number | null;
    dispute?: VisitDispute | null;
}

export type VisitVariant = 'owner' | 'public';

export interface OdometerPoint {
    date: string; // YYYY-MM-DD
    km: number;
    anomaly: boolean;
}

export interface VehiclePublic {
    public_id: string;
    vin: string;
    brand: string;
    model: string;
    year: number;
    color: string | null;
    engine: string | null;
    status: 'unclaimed' | 'claimed' | 'verified';
    status_label: string;
    plate: string | null; // maskalangan
    owners_count: number;
    /** Egasi yuklagan rasm (imzolangan URL'lar) yoki null. */
    photo?: VehiclePhotoUrls | null;
}

export interface ShareSummary {
    visits_count: number;
    workshops_count: number;
    verified_workshop_visits: number;
    first_visit_date: string | null;
    last_visit_date: string | null;
    last_km: number | null;
    max_km: number | null;
    anomalies: number;
    open_disputes: number;
    blocked_workshop_visits: number;
    late_entries: number;
    corrected: number;
    trust: {
        average: number | null;
        level: TrustLevel | null;
        level_label: string | null;
        counts: Record<TrustLevel, number>;
    };
}

// ---------------------------------------------------------------------------
// Inertia shared props va ega kabineti (Garage) DTO'lari — HandleInertiaRequests, Garage/Vehicle controllerlari.

export type PlatformRole = 'user' | 'moderator' | 'super_admin';

export interface AuthUser {
    public_id: string;
    name: string;
    phone: string;
    platform_role: PlatformRole;
    workshops: { slug: string; name: string; role: 'admin' | 'mechanic' | string }[];
}

export interface FlashShare {
    vehicle: string;
    public_id: string;
    url: string;
    label: string | null;
    expires_at: string;
}

export interface FlashGrant {
    vehicle: string;
    code: string;
    expires_at: string;
    ttl_seconds: number;
}

export interface Flash {
    success: string | null;
    error: string | null;
    share: FlashShare | null;
    grant: FlashGrant | null;
}

/** FR-11: navbar qo'ng'irog'i (HandleInertiaRequests::notificationsPayload). */
export interface AppNotification {
    id: string;
    title: string;
    body: string;
    /** Nisbiy yo'l: `/garage/...` yoki `/workshop/{slug}/...`. */
    url: string | null;
    color: string | null;
    created_at: string | null;
    read_at: string | null;
}

export interface SharedProps {
    auth: { user: AuthUser | null };
    flash: Flash;
    pendingTransfers: number;
    notifications: { unread: number; items: AppNotification[] };
    errors: Record<string, string>;
    [key: string]: unknown;
}

export type VehicleStatus = 'unclaimed' | 'claimed' | 'verified';

/** Mashina rasmi: imzolangan vaqtinchalik URL'lar (vehicles.photo.show, ~2 soat). full ≤ 1600 px, thumb ≤ 480 px (WebP). */
export interface VehiclePhotoUrls {
    full: string;
    thumb: string;
}
export type OwnershipStatus = 'pending_verification' | 'active' | 'rejected' | 'ended';

/** Joriy foydalanuvchining shu mashinaga egaligi (VehicleController@show). */
export interface VehicleOwnership {
    status: OwnershipStatus;
    status_label: string;
    has_document: boolean;
    rejection_reason: string | null;
}

export interface GarageVehicle {
    public_id: string;
    vin: string;
    brand: string;
    model: string;
    year: number;
    color: string;
    status: VehicleStatus;
    status_label: string;
    plate: string | null;
    ownership_status: OwnershipStatus | null;
    ownership_status_label: string | null;
    visits_count: number;
    anomalies_count: number;
    disputed_count: number;
    last_km: number | null;
    last_visit_date: string | null;
    photo?: VehiclePhotoUrls | null;
}

export interface IncomingTransfer {
    public_id: string;
    expires_at: string | null;
    vehicle: { brand: string; model: string; year: number; vin: string; color: string };
}

export interface RejectedClaim {
    id: number;
    reason: string;
    rejected_at: string | null;
    vehicle: { brand: string; model: string; year: number; vin: string };
}

export interface VehicleDetail {
    public_id: string;
    vin: string;
    brand: string;
    model: string;
    year: number;
    color: string;
    engine: string | null;
    status: VehicleStatus;
    status_label: string;
    plate: string | null;
    plates: { plate: string; valid_from: string | null; valid_to: string | null }[];
    owners_count: number;
    ownership_status: OwnershipStatus | null;
    ownership_status_label: string | null;
    ownership?: VehicleOwnership | null;
    qr_url: string;
    photo?: VehiclePhotoUrls | null;
}

export interface VehicleStats {
    visits_count: number;
    last_km: number | null;
    anomalies: number;
    owners_count: number;
}

export interface ShareLinkItem {
    public_id: string;
    label: string | null;
    expires_at: string;
    view_count: number;
    last_viewed_at: string | null;
    created_at: string | null;
}

export interface OutgoingTransfer {
    public_id: string;
    to_phone: string;
    expires_at: string | null;
    /** false — taklif paytida qabul qiluvchi ro'yxatdan o'tmagan edi (taklif unga bog'lanmagan). */
    recipient_linked: boolean;
    /** Shu telefon bilan foydalanuvchi hozir mavjudmi. */
    recipient_registered: boolean;
}

export interface VinConflict {
    type: 'unclaimed' | 'taken';
    vin: string;
    vehicle: { public_id: string; vin: string; brand: string; model: string; year: number; color: string } | null;
    /** `taken` holatida: serverdan kelgan yagona tushuntirish matni (toast bilan bir xil). */
    message?: string;
}
