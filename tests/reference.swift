import Foundation
import CoreImage
import Vision

// Genere un code-barres de reference avec CoreImage (CIBarcodeGenerator)
func referenceBarcode(payload: String, symbology: VNBarcodeSymbology) -> CIImage? {
    guard let data = payload.data(using: .utf8) else { return nil }
    let descriptor: CIBarcodeDescriptor
    switch symbology {
    case .ean13:
        descriptor = CIOneDimensionalCodeDescriptor(payload: data, symbology: .ean13, minSize: nil, maxSize: nil, quietSpace: 20)
    case .code128:
        descriptor = CIOneDimensionalCodeDescriptor(payload: data, symbology: .code128, minSize: nil, maxSize: nil, quietSpace: 20)
    default:
        return nil
    }
    let filter = CIFilter(name: "CIBarcodeGenerator")
    filter?.setValue(descriptor, forKey: "inputMessage")
    guard let out = filter?.outputImage else { return nil }
    let scaled = out.transformed(by: CGAffineTransform(scaleX: 4, y: 4))
    let ctx = CIContext()
    guard let cg = ctx.createCGImage(scaled, from: scaled.extent) else { return nil }
    let rep = NSBitmapImageRep(cgImage: cg)
    guard let png = rep.representation(using: .png, properties: [:]) else { return nil }
    let url = URL(fileURLWithPath: "/var/folders/3p/3bfmwrj96nzcp2s_wdl9z0t40000gn/T/opencode/barcode-test/ref_\(symbology.rawValue).png")
    try? png.write(to: url)
    return scaled
}

func scan(_ image: CIImage, label: String) {
    let handler = VNImageRequestHandler(ciImage: image, options: [:])
    let req = VNDetectBarcodesRequest()
    try? handler.perform([req])
    let results = req.results ?? []
    if results.isEmpty {
        print("\(label)\tAUCUN CODE DETECTE")
    } else {
        for r in results {
            print("\(label)\t\(r.payloadStringValue ?? "nil") [\(r.symbology.rawValue)]")
        }
    }
}

let ean = referenceBarcode(payload: "4006381333931", symbology: .ean13)
if let ean {
    scan(ean, label: "reference EAN13 (CIBarcodeGenerator)")
} else {
    print("generation reference EAN13 impossible")
}

let c128 = referenceBarcode(payload: "X1Y2Z3", symbology: .code128)
if let c128 {
    scan(c128, label: "reference Code128 (CIBarcodeGenerator)")
} else {
    print("generation reference Code128 impossible")
}
