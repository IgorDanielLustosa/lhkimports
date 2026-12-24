import { keepPreviousData, useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { api, ApiError } from "./api";

export type User = {
  id: number;
  name: string;
  email: string;
  email_verified: boolean;
  mfa: boolean;
  role: string;
  permissions: string[];
};
/** Mudança de perfil que a pessoa convidada está ativando. */
export type Activation = {
  from: string;
  to: string;
  status: "pending_invitation" | "pending_email_verification" | "pending_mfa_setup";
  expires_at: string;
};
export type Category = { id: number; parent_id: number | null; name: string; slug: string };
export type Brand = { id: number; name: string; slug: string };
export type Banner = {
  id: number;
  title: string;
  subtitle: string | null;
  link: string;
  image: string | null;
};
export type AnnouncedCoupon = {
  code: string;
  type: string;
  value: number;
  min_items_cents: number;
};
export type ShopData = {
  categories: Category[];
  brands: Brand[];
  banners: Banner[];
  coupon: AnnouncedCoupon | null;
};
export type ProductCard = {
  id: number;
  name: string;
  slug: string;
  summary: string | null;
  brand: string | null;
  image: string | null;
  price_cents: number;
  regular_cents: number;
  in_stock: boolean;
  /** Preenchido quando o produto tem uma única opção. */
  variant_id: number | null;
  rating: number | null;
  reviews: number;
};
export type ProductDetail = {
  id: number;
  name: string;
  slug: string;
  summary: string | null;
  description: string;
  weight_g: number | null;
  height_cm: number | null;
  width_cm: number | null;
  length_cm: number | null;
  brand: { name: string; slug: string } | null;
  images: string[];
  category: { name: string; slug: string };
  variants: {
    id: number;
    name: string;
    sku: string | null;
    price_cents: number;
    regular_cents: number;
    stock: number;
  }[];
  rating: { average: number; count: number };
  reviews: {
    id: number;
    rating: number;
    comment: string | null;
    author: string;
    created_at: string;
  }[];
  related: ProductCard[];
};
export type CartLine = {
  id: number;
  variant_id: number;
  quantity: number;
  product: string;
  slug: string;
  variant: string;
  image: string | null;
  price_cents: number;
  stock: number;
  available: boolean;
};
export type Cart = {
  items: CartLine[];
  items_cents: number;
  shipping_options: { id: number; name: string; days: number; price_cents: number }[];
  shipping_cents: number | null;
  coupon_error: string | null;
  coupon_needs_cpf: boolean;
  discount_cents: number;
  total_cents: number;
  available: boolean;
};
export type Address = {
  id: number;
  recipient: string;
  phone: string;
  zip: string;
  street: string;
  number: string;
  complement: string | null;
  district: string;
  city: string;
  state: string;
};
export type OrderItem = {
  id: number;
  product_name: string;
  variant_name: string;
  unit_price_cents: number;
  quantity: number;
  variant?: { product_id: number };
};
export type OrderRequest = {
  id: number;
  type: string;
  reason: string;
  status: string;
  answer: string | null;
  created_at: string;
};
export type Order = {
  id: string;
  status: string;
  total_cents: number;
  items_cents: number;
  discount_cents: number;
  shipping_cents: number;
  shipping_method: string;
  shipping_days: number;
  carrier: string | null;
  tracking_code: string | null;
  expires_at: string;
  created_at: string;
  shipping_address: Address;
  items: OrderItem[];
  requests?: OrderRequest[];
  histories?: { id: number; status: string; created_at: string }[];
};
export type Page<T> = { data: T[]; current_page: number; last_page: number; total: number };

export function useUser() {
  return useQuery({
    queryKey: ["eu"],
    staleTime: 60_000,
    retry: false,
    queryFn: () =>
      api<{ user: User }>("/eu").then(
        (result) => result.user,
        (error: unknown) => {
          if (error instanceof ApiError && error.status === 401) return null;
          throw error;
        },
      ),
  });
}

/** Escolhas do fechamento; a API recalcula tudo a partir delas. */
export type CartChoices = {
  cupom?: string | undefined;
  endereco?: number | undefined;
  entrega?: number | undefined;
};

export function useCart(choices: CartChoices = {}) {
  const { data: user } = useUser();
  const query = new URLSearchParams(
    Object.entries(choices).flatMap(([key, value]) => (value ? [[key, String(value)]] : [])),
  ).toString();
  return useQuery({
    queryKey: ["carrinho", query],
    enabled: Boolean(user?.email_verified),
    placeholderData: keepPreviousData,
    queryFn: () => api<{ data: Cart }>(`/carrinho?${query}`).then((result) => result.data),
  });
}

export function useApi<T>(path: string, enabled = true) {
  return useQuery({
    queryKey: ["api", path],
    queryFn: () => api<T>(path),
    enabled,
    retry: false,
  });
}

/** Executa uma ação e atualiza os dados da tela em seguida. */
export function useAction<Input, Output = unknown>(
  action: (input: Input) => Promise<Output>,
  onDone?: (output: Output) => void,
) {
  const client = useQueryClient();
  return useMutation<Output, ApiError, Input>({
    mutationFn: action,
    onSuccess: async (output) => {
      onDone?.(output);
      await client.invalidateQueries();
    },
  });
}
