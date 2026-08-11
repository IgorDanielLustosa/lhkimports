import catTecnologia from "@/assets/cat-tecnologia.jpg";
import catEletronicos from "@/assets/cat-eletronicos.jpg";
import catMobilidade from "@/assets/cat-mobilidade.jpg";
import catGames from "@/assets/cat-games.jpg";
import catPerfumes from "@/assets/cat-perfumes.jpg";
import catInformatica from "@/assets/cat-informatica.jpg";
import catAcessorios from "@/assets/cat-acessorios.jpg";

export type Category = {
  title: string;
  description: string;
  image?: string;
  alt?: string;
  highlight?: boolean;
};

export const categories: Category[] = [
  {
    title: "Tecnologia",
    description: "Smartphones, notebooks, computadores, componentes e acessórios.",
    image: catTecnologia,
    alt: "Notebook e smartphone modernos sobre superfície escura",
  },
  {
    title: "Eletrônicos",
    description: "Áudio, vídeo, acessórios e dispositivos tecnológicos.",
    image: catEletronicos,
    alt: "Fone de ouvido premium sobre mesa escura",
  },
  {
    title: "Mobilidade",
    description: "Bicicletas elétricas e produtos relacionados.",
    image: catMobilidade,
    alt: "Bicicleta elétrica em estúdio com iluminação dourada",
  },
  {
    title: "Games",
    description: "Consoles, controles, jogos e acessórios.",
    image: catGames,
    alt: "Controle de videogame sobre superfície escura",
  },
  {
    title: "Perfumes",
    description: "Fragrâncias e produtos selecionados.",
    image: catPerfumes,
    alt: "Frasco de perfume em vidro com reflexos dourados",
  },
  {
    title: "Informática",
    description: "Placas de vídeo, processadores, SSDs, memórias e periféricos.",
    image: catInformatica,
    alt: "Placa de vídeo e componentes de computador",
  },
  {
    title: "Acessórios",
    description: "Fones, carregadores, relógios, cabos e outros acessórios.",
    image: catAcessorios,
    alt: "Relógio inteligente, fone e cabo organizados sobre mesa escura",
  },
  {
    title: "Sob encomenda",
    description: "Não encontrou? Solicite qualquer produto.",
    highlight: true,
  },
];

export const steps = [
  {
    number: "01",
    title: "Você encontra",
    text: "Encontrou um produto que deseja? Envie o nome, modelo, foto ou link.",
  },
  {
    number: "02",
    title: "Nós verificamos",
    text: "Nossa equipe analisa disponibilidade, condições e valores.",
  },
  {
    number: "03",
    title: "Você recebe a proposta",
    text: "Apresentamos as informações necessárias para você decidir com tranquilidade.",
  },
  {
    number: "04",
    title: "Nós cuidamos da aquisição",
    text: "Após sua aprovação, cuidamos do processo.",
  },
  {
    number: "05",
    title: "Você recebe",
    text: "Acompanhamos o processo até a entrega do produto.",
  },
];

export const benefits = [
  {
    title: "Atendimento personalizado",
    text: "Você fala diretamente com nossa equipe.",
  },
  { title: "Praticidade", text: "Você não precisa perder horas procurando." },
  {
    title: "Curadoria",
    text: "Analisamos as informações do produto antes de apresentar a proposta.",
  },
  {
    title: "Acompanhamento",
    text: "Você recebe orientação durante todo o processo.",
  },
];

export const faq = [
  {
    q: "Como faço uma encomenda?",
    a: "Você informa o produto que deseja através do formulário ou WhatsApp.",
  },
  {
    q: "Posso enviar um link do produto?",
    a: "Sim. O link ajuda nossa equipe a identificar exatamente o produto desejado.",
  },
  {
    q: "Posso solicitar um produto que não está no site?",
    a: "Sim. Trabalhamos com solicitações personalizadas.",
  },
  {
    q: "Como recebo o orçamento?",
    a: "Após analisar sua solicitação, nossa equipe entra em contato pelo WhatsApp.",
  },
  {
    q: "Preciso pagar antes?",
    a: "As condições de pagamento são informadas pela equipe durante o atendimento.",
  },
  {
    q: "Quanto tempo demora?",
    a: "O prazo pode variar conforme o produto e as condições da solicitação. Nossa equipe informa os detalhes durante o atendimento.",
  },
  {
    q: "Vocês entregam?",
    a: "As condições de entrega são combinadas durante o atendimento, de acordo com a solicitação.",
  },
];
