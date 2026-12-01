// Fixed reference test only; never use as a general archive converter.
package main

import (
    "bytes"
    "crypto/sha256"
    "encoding/binary"
    "fmt"
    "hash/crc32"
    "io"
    "os"

    "github.com/nwaples/rardecode/v2"
)

const sourceSHA = "0944932546b994f282cdb3ac724112c312d406b4c1aecfe1eaf9e734e8f96aa2"
const memberSHA = "2eaebb4c18cdef7f20089f8a2fa3475bc59c2a193f66e2f1513609a4bef13e22"

func verify(raw []byte) error {
    r, err := rardecode.NewReader(bytes.NewReader(raw), rardecode.MaxDictionarySize(16<<20))
    if err != nil { return err }
    for i := 1; i <= 2; i++ {
        h, err := r.Next()
        if err != nil { return err }
        if h.Name != fmt.Sprintf("stest%d.txt", i) || h.UnPackedSize != 2048 || !h.Mode().IsRegular() {
            return fmt.Errorf("unexpected typed header")
        }
        data, err := io.ReadAll(io.LimitReader(r,2049))
        if err != nil { return err }
        if len(data) != 2048 || crc32.ChecksumIEEE(data) != 0xc5b7e6a2 ||
            fmt.Sprintf("%x",sha256.Sum256(data)) != memberSHA {
            return fmt.Errorf("expanded content mismatch")
        }
    }
    if _, err := r.Next(); err != io.EOF { return fmt.Errorf("unexpected end: %v",err) }
    return nil
}

func run() error {
    f, err := os.Open("/fixtures/rar3-solid.rar")
    if err != nil { return err }
    defer f.Close()
    raw, err := io.ReadAll(io.LimitReader(f,222))
    if err != nil { return err }
    if len(raw) != 221 || fmt.Sprintf("%x",sha256.Sum256(raw)) != sourceSHA { return fmt.Errorf("fixture mismatch") }
    if err := verify(raw); err != nil { return err }
    fmt.Println("Two typed solid members matched 4096 bytes, upstream CRC and independent UnRAR SHA256")
    bad := bytes.Clone(raw)
    member := 7 + int(binary.LittleEndian.Uint16(raw[12:14]))
    offset := member + int(binary.LittleEndian.Uint16(raw[member+5:member+7])) + 30
    bad[offset] ^= 0xff
    if err := verify(bad); err == nil { return fmt.Errorf("corruption accepted") }
    fmt.Println("Corrupted compressed stream refused")
    return nil
}

func main() {
    if err := run(); err != nil { fmt.Fprintln(os.Stderr, err); os.Exit(1) }
}
