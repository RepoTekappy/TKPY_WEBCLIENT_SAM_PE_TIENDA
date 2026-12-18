using System;
using System.Collections.Generic;
using System.Drawing;
using System.Drawing.Printing;
using System.Drawing.Imaging;
using System.IO;

// Windows driver printing, not RAW ESC/POS: works with printers installed in Windows.
public sealed class IzipayPrinter
{
    public sealed class Row { public string Text; public bool Double; public bool Image; public bool Break; }
    private readonly List<Row> rows;
    private readonly string logo;
    private int cursor;
    public int PageCount { get; private set; }

    public IzipayPrinter(string data, string imageId, string logoPath)
    {
        if (String.IsNullOrEmpty(data) || data.Length > 500000) throw new ArgumentException("Voucher vacio o demasiado grande.");
        logo = logoPath;
        rows = Parse(data, imageId);
        if (rows.Exists(r => r.Image) && !File.Exists(logo)) throw new IOException("Falta DCCOK.BMP. No se imprimio el voucher.");
    }

    public static List<Row> Parse(string data, string imageId)
    {
        var result = new List<Row>();
        string[] copies = data.Replace("\r\n", "\n").Replace('\r', '\n').Split('\x0e');
        int lineNumber = 0;
        foreach (string copy in copies)
        {
            if (String.IsNullOrWhiteSpace(copy)) continue;
            if (result.Count > 0) result.Add(new Row { Break = true });
            bool hasImage = false;
            foreach (string source in copy.Split('\n'))
            {
                lineNumber++;
                // The documented blank-line marker is 32 1B 20 (hex).
                // It may be preceded by alignment spaces or a font prefix.
                // Consume only that exact marker, preserving all visible text.
                string raw = source.Replace("2\u001b ", "");
                bool formatted = raw.Length > 0 && "ABCD".IndexOf(raw[0]) >= 0;
                bool large = formatted && (raw[0] == 'B' || raw[0] == 'D');
                string text = formatted ? raw.Substring(1) : raw;
                // Compatibility with the supplied IZIPAY test-card voucher:
                // A + 12 11 1E + banner text. These bytes are not printable glyphs.
                // Keep the documented A/B/C/D font and all visible banner text.
                // Match only the observed leading sequence, not arbitrary controls.
                if (formatted && text.StartsWith("\u0012\u0011\u001e")) text = text.Substring(3);
                string directive = text.TrimStart(' ');
                if (directive.StartsWith("2\u001c"))
                {
                    // Never use a filename supplied by the voucher as a filesystem path.
                    if (!directive.StartsWith("2\u001cB")) throw new ArgumentException("Indicador de imagen no soportado en linea " + lineNumber + ".");
                    result.Add(new Row { Image = true }); hasImage = true; continue;
                }
                // The manual maps inverse C/D to normal A/B for faster printing.
                text = text.Replace("\t", "    ");
                for (int column = 0; column < text.Length; column++)
                    if (Char.IsControl(text[column])) throw new ArgumentException(
                        "Control de voucher no soportado: U+" + ((int)text[column]).ToString("X4") +
                        " (linea " + lineNumber + ", columna " + (column + 1) + "). " +
                        "No se envio a la impresora. Revisar el campo print_data de IZIPAY.");
                int columns = large ? 19 : 38;
                if (text.Length == 0) result.Add(new Row { Text = "", Double = large });
                for (int i = 0; i < text.Length; i += columns)
                    result.Add(new Row { Text = text.Substring(i, Math.Min(columns, text.Length - i)), Double = large });
            }
            if (imageId == "1" && !hasImage) result.Add(new Row { Image = true });
        }
        if (result.Count == 0) throw new ArgumentException("Voucher sin contenido.");
        return result;
    }

    // Size each receipt to its contents, capped at 11 inches for long reports.
    private int PageHeight(int widthMm)
    {
        float height = 40; // reserve top/bottom driver margins (hundredths of an inch)
        for (int i = cursor; i < rows.Count && !rows[i].Break; i++)
        {
            Row row = rows[i];
            if (row.Image)
            {
                using (Image image = Image.FromFile(logo))
                    height += Math.Min(widthMm / 25.4f * 100 - 20, image.Width * 100f / 203f) * image.Height / image.Width + 9;
            }
            else height += (row.Double ? 17f : 8.5f) * 100f / 72f * 1.25f;
            if (height >= 1100) return 1100;
        }
        return Math.Max(120, (int)Math.Ceiling(height));
    }

    // Shared renderer for the physical driver and non-printing PNG verification.
    private bool DrawPage(Graphics g, RectangleF area)
    {
        if (area.Width < 72 || area.Height < 72) throw new InvalidOperationException("Area de impresion demasiado pequena.");
        // TEKAPPY 18-12-2026: texto en negrita y sin antialias (solo negro puro). En termica el antialias
        // se imprime como gris tramado y las letras quedan claras.
        g.TextRenderingHint = System.Drawing.Text.TextRenderingHint.SingleBitPerPixelGridFit;
        float normalSize = Math.Min(8.5f, area.Width / (38f * 0.61f));
        using (var normal = new Font("Courier New", normalSize, FontStyle.Bold, GraphicsUnit.Point))
        using (var large = new Font("Courier New", normalSize * 2, FontStyle.Bold, GraphicsUnit.Point))
        using (var format = (StringFormat)StringFormat.GenericTypographic.Clone())
        {
            format.FormatFlags |= StringFormatFlags.MeasureTrailingSpaces | StringFormatFlags.NoWrap;
            float y = area.Top;
            while (cursor < rows.Count)
            {
                Row row = rows[cursor];
                if (row.Break) { cursor++; break; }
                Font font = row.Double ? large : normal;
                float height = font.SizeInPoints * 1.25f;
                if (row.Image)
                {
                    using (Image image = Image.FromFile(logo))
                    {
                        float width = Math.Min(area.Width, image.Width * 72f / 203f);
                        height = width * image.Height / image.Width + 6;
                        if (height > area.Height) throw new InvalidOperationException("Logo mayor que el area imprimible.");
                        if (y + height > area.Bottom) break;
                        g.DrawImage(image, area.Left + (area.Width - width) / 2, y, width, height - 6);
                    }
                }
                else
                {
                    if (y + height > area.Bottom) break;
                    g.DrawString(row.Text, font, Brushes.Black, new PointF(area.Left, y), format);
                }
                cursor++; y += height;
            }
        }
        PageCount++;
        return cursor < rows.Count;
    }

    public string Print(string printerName, int widthMm)
    {
        if (widthMm < 50 || widthMm > 110) throw new ArgumentException("Ancho de papel invalido (50 a 110 mm).");
        using (var doc = new PrintDocument())
        {
            if (!String.IsNullOrWhiteSpace(printerName)) doc.PrinterSettings.PrinterName = printerName;
            if (!doc.PrinterSettings.IsValid) throw new InvalidOperationException("Impresora no disponible para la cuenta de PHP: " + printerName);
            string selected = doc.PrinterSettings.PrinterName;
            if (selected.IndexOf("PDF", StringComparison.OrdinalIgnoreCase) >= 0 ||
                selected.IndexOf("XPS", StringComparison.OrdinalIgnoreCase) >= 0 || selected.Equals("Fax", StringComparison.OrdinalIgnoreCase))
                throw new InvalidOperationException("Seleccione una impresora fisica de comprobantes.");
            doc.DocumentName = "IZIPAY - " + DateTime.Now.ToString("yyyyMMdd HHmmss");
            doc.PrinterSettings.Copies = 1;
            doc.PrinterSettings.PrintToFile = false;
            doc.PrintController = new StandardPrintController();
            doc.DefaultPageSettings.PaperSize = new PaperSize("IZIPAY", (int)Math.Round(widthMm / 25.4 * 100), 1100);
            doc.DefaultPageSettings.Landscape = false;
            doc.DefaultPageSettings.Margins = new Margins(10, 10, 10, 10);
            doc.QueryPageSettings += delegate(object sender, QueryPageSettingsEventArgs e)
            {
                e.PageSettings.PaperSize = new PaperSize("IZIPAY", (int)Math.Round(widthMm / 25.4 * 100), PageHeight(widthMm));
            };
            doc.PrintPage += delegate(object sender, PrintPageEventArgs e)
            {
                e.Graphics.PageUnit = GraphicsUnit.Point;
                e.Graphics.TranslateTransform(-e.PageSettings.HardMarginX * .72f, -e.PageSettings.HardMarginY * .72f);
                RectangleF area = e.PageSettings.PrintableArea;
                area.Inflate(-8, -8);
                area = new RectangleF(area.X * .72f, area.Y * .72f, area.Width * .72f, area.Height * .72f);
                e.HasMorePages = DrawPage(e.Graphics, area);
            };
            cursor = 0; PageCount = 0;
            doc.Print();
            return selected;
        }
    }

    public void Preview(string directory, int widthMm)
    {
        if (widthMm < 50 || widthMm > 110) throw new ArgumentException("Ancho invalido.");
        Directory.CreateDirectory(directory);
        cursor = 0; PageCount = 0;
        bool more;
        do
        {
            int pageHeight = PageHeight(widthMm);
            using (var bitmap = new Bitmap((int)(widthMm / 25.4 * 300), pageHeight * 3))
            {
                bitmap.SetResolution(300, 300);
                using (Graphics g = Graphics.FromImage(bitmap))
                {
                    g.Clear(Color.White);
                    // Both preview and physical output use points (1/72 inch).
                    g.PageUnit = GraphicsUnit.Point;
                    more = DrawPage(g, new RectangleF(7.2f, 7.2f, widthMm / 25.4f * 72 - 14.4f, pageHeight * .72f - 14.4f));
                }
                bitmap.Save(Path.Combine(directory, "voucher-" + PageCount + ".png"), ImageFormat.Png);
            }
        } while (more);
    }
}
