import { QRCodeSVG } from "qrcode.react";
import { Notice } from "@/components/market/ui";

export function MfaQr({ uri, secret }: { uri: string; secret: string }) {
  return (
    <>
      <p className="text-sm text-muted-foreground">
        Para proteger sua conta, configure um aplicativo autenticador, como Google Authenticator ou
        Microsoft Authenticator. Escaneie o QR Code abaixo e informe o código gerado pelo
        aplicativo.
      </p>
      <div className="w-fit rounded-xl bg-white p-3">
        <QRCodeSVG value={uri} size={176} title="Código QR para o autenticador" />
      </div>
      <p className="text-xs text-muted-foreground">
        Ou digite a chave: <span className="font-mono break-all">{secret}</span>
      </p>
    </>
  );
}

export function RecoveryCodes({ codes }: { codes: string[] }) {
  return (
    <>
      <Notice>
        Guarde estes códigos em lugar seguro: eles não serão mostrados de novo e cada um funciona
        uma vez, caso você perca o celular.
      </Notice>
      <ul className="grid grid-cols-2 gap-2 font-mono text-sm">
        {codes.map((code) => (
          <li key={code}>{code}</li>
        ))}
      </ul>
    </>
  );
}
