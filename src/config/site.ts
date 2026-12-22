/**
 * Configuração central do site.
 * Altere aqui os dados da empresa — nenhum segredo deve ser colocado neste arquivo.
 */

export const site = {
  name: "LHK Imports",
  /** Endereço público, sem barra no final. */
  url: "https://lhkimports.com.br",
  legalName: "", // TODO: preencher razão social
  cnpj: "", // TODO: preencher CNPJ
  email: "", // TODO: preencher e-mail de contato
  dataProtectionOfficer: "", // TODO: responsável pelo tratamento de dados (LGPD)
  tagline: "Você procura. Nós encontramos.",
  shortDescription:
    "Compras sob encomenda com atendimento personalizado, praticidade e eficiência.",
  /** Somente dígitos, formato internacional. */
  whatsappNumber: "556194063091",
  whatsappDisplay: "+55 61 9406-3091",
  /** Deixe vazio até que a URL oficial seja informada. */
  instagramUrl: "",
  instagramHandle: "",
  serviceArea: {
    primary: "Brasília – Distrito Federal",
    df: [
      "Plano Piloto",
      "Águas Claras",
      "Taguatinga",
      "Samambaia",
      "Gama",
      "Santa Maria",
      "Recanto das Emas",
      "Park Way",
      "Núcleo Bandeirante",
      "Riacho Fundo",
      "Candangolândia",
      "São Sebastião",
      "Lago Sul",
      "Lago Norte",
      "Vicente Pires",
      "Ceilândia",
    ],
    entornoSul: [
      "Cidade Ocidental – GO",
      "Valparaíso de Goiás – GO",
      "Novo Gama – GO",
      "Luziânia – GO",
    ],
  },
} as const;

export const nav = [
  { label: "Início", href: "/#inicio" },
  { label: "Loja", href: "/loja" },
  { label: "Como funciona", href: "/#como-funciona" },
  { label: "Categorias", href: "/#categorias" },
  { label: "Sob encomenda", href: "/#sob-encomenda" },
  { label: "Dúvidas", href: "/#duvidas" },
];
