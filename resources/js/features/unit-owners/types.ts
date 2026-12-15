export type UnitOwnership = {
    contractId: number;
    roomId: number;
    roomNumber: string;
    roomTypeName: string;
    startsOn: string;
    endsOn: string | null;
    sharePercent: string;
};

export type UnitOwnerBank = {
    bankName: string;
    accountName: string;
    accountNumberMasked: string;
    swiftCode: string | null;
};

export type OwnableRoom = {
    id: number;
    number: string;
    roomTypeName: string;
    /** The first night a new ownership can start. */
    availableFrom: string;
};

export type UnitOwnerRow = {
    id: number;
    kind: string;
    name: string;
    identityNumber: string | null;
    gender: string | null;
    phone: string | null;
    email: string | null;
    address: string | null;
    registrationNumber: string | null;
    picName: string | null;
    picIdentityNumber: string | null;
    picGender: string | null;
    picPhone: string | null;
    picEmail: string | null;
    notes: string | null;
    loginEmail: string | null;
    loginStatus: string | null;
    canResend: boolean;
    bank: UnitOwnerBank | null;
    units: UnitOwnership[];
};
