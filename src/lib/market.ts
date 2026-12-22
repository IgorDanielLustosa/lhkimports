import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { api, ApiError } from "./api";

export type User = {
  id: number;
  name: string;
  email: string;
  email_verified: boolean;
  mfa: boolean;
  role: string;
  permissions: string[];
  store: { id: number; name: string; status: string } | null;
};
export type Category = { id: number; parent_id: number | null; name: string; slug: string };
export type ProductCard = {
  name: string;
  slug: string;
  brand: string | null;
  image: string | null;
  price_cents: number;
  in_stock: boolean;
  store: { name: string; slug: string };
};
export type ProductDetail = {
  name: string;
  slug: string;
  brand: string | null;
  description: string;
  images: string[];
  category: { name: string; slug: string };
  store: {
    name: string;
    slug: string;
    description: string | null;
    shipping_cents: number;
    shipping_days: number;
  };
  variants: { id: number; name: string; price_cents: number; stock: number }[];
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
  stores: {
    id: number;
    name: string;
    shipping_cents: number;
    shipping_days: number;
    items: CartLine[];
  }[];
  items_cents: number;
  shipping_cents: number;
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
};
export type SellerOrder = {
  id: number;
  order_id: string;
  status: string;
  items_cents: number;
  shipping_cents: number;
  commission_cents: number;
  carrier: string | null;
  tracking_code: string | null;
  created_at: string;
  items: OrderItem[];
  store?: { id: number; name: string };
  shipping_address?: Address | null;
};
export type Order = {
  id: string;
  status: string;
  total_cents: number;
  items_cents: number;
  shipping_cents: number;
  expires_at: string;
  created_at: string;
  shipping_address: Address;
  seller_orders: SellerOrder[];
  histories?: { id: number; seller_order_id: number | null; status: string; created_at: string }[];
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

export function useCart(enabled = true) {
  const { data: user } = useUser();
  return useQuery({
    queryKey: ["carrinho"],
    enabled: enabled && Boolean(user?.email_verified),
    queryFn: () => api<{ data: Cart }>("/carrinho").then((result) => result.data),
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
