import { describe, expect, it } from "vitest";
import { formatCpf, formatPhone } from "./br";

describe("formatos do Brasil", () => {
  it("formata celular, fixo e número com código do país", () => {
    expect(formatPhone("61999991234")).toBe("(61) 99999-1234");
    expect(formatPhone("6133331234")).toBe("(61) 3333-1234");
    expect(formatPhone("+55 61 99999-1234")).toBe("(61) 99999-1234");
    expect(formatPhone("55999991234")).toBe("(55) 99999-1234");
  });
  it("não mexe no que está incompleto", () => {
    expect(formatPhone("9999-1234")).toBe("9999-1234");
    expect(formatCpf("529982")).toBe("529982");
    expect(formatCpf("52998224725")).toBe("529.982.247-25");
  });
});
